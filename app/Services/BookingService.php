<?php

namespace App\Services;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\DayLevel;
use App\Enums\UserRole;
use App\Exceptions\BookingActionException;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\JobReport;
use App\Models\ServiceType;
use App\Models\User;
use App\Support\ReferenceCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The booking workflow (Section 5, General Workflow; Table 5.3 statuses).
 *
 * Every status change goes through transition(), which checks the allowed
 * transitions in BookingStatus and writes the activity log. Each decision runs in
 * a transaction with a row lock, so two staff members cannot decide on the same
 * request at the same time.
 */
class BookingService
{
    public function __construct(private readonly AvailabilityService $availability) {}

    /**
     * Save a new request from the booking page (or one entered by staff from a call
     * or Messenger). A request for a Full day is saved as Waitlisted.
     *
     * @param  array{service_type_id: int, area_id: int, preferred_date: string, units_count: int, full_name: string, contact_number: string, service_address: string, problem_description?: ?string}  $data
     */
    public function createRequest(array $data, BookingSource $source, ?User $staff = null): Booking
    {
        $service = ServiceType::findOrFail($data['service_type_id']);
        $date = CarbonImmutable::parse($data['preferred_date']);
        $level = $this->availability->levelFor($service, $date);

        if ($level === DayLevel::Closed && $staff === null) {
            throw ValidationException::withMessages([
                'preferred_date' => 'The shop is closed on that day. Please pick another day.',
            ]);
        }

        return DB::transaction(function () use ($data, $source, $staff, $level) {
            // A returning customer is matched by phone number. Their saved name and
            // address are never overwritten by an anonymous form.
            $customer = Customer::findByPhone($data['contact_number']) ?? Customer::create([
                'area_id' => $data['area_id'],
                'full_name' => $data['full_name'],
                'contact_number' => $data['contact_number'],
                'address' => $data['service_address'],
            ]);

            $booking = new Booking([
                'customer_id' => $customer->customer_id,
                'service_type_id' => $data['service_type_id'],
                'area_id' => $data['area_id'],
                'source' => $source,
                'service_address' => $data['service_address'],
                'preferred_date' => $data['preferred_date'],
                'units_count' => $data['units_count'],
                'problem_description' => $data['problem_description'] ?? null,
            ]);

            $booking->status = $level === DayLevel::Full ? BookingStatus::Waitlisted : BookingStatus::Pending;
            $booking->reference_code = ReferenceCode::generate(
                'CT',
                fn (string $code) => Booking::where('reference_code', $code)->exists(),
            );
            $booking->save();

            ActivityLogger::log('booking.requested', 'bookings', $booking->booking_id, null, [
                'reference_code' => $booking->reference_code,
                'status' => $booking->status,
                'source' => $source,
                'service_type_id' => $booking->service_type_id,
                'preferred_date' => $booking->preferred_date,
            ], $staff);

            return $booking;
        });
    }

    /**
     * Confirm a request and set its date and time. If the day is Full or Closed the
     * Administrator must tick "accept anyway" ($override), because the final decision
     * stays with the manager (workload depends on the unit, the issue and the situation).
     */
    public function confirm(Booking $booking, string $date, string $time, ?int $technicianId, User $admin, bool $override = false): Booking
    {
        return DB::transaction(function () use ($booking, $date, $time, $technicianId, $admin, $override) {
            $booking = $this->lock($booking);
            $day = CarbonImmutable::parse($date);
            $level = $this->availability->levelFor($booking->serviceType, $day, $booking->booking_id);

            if (in_array($level, [DayLevel::Full, DayLevel::Closed], true) && ! $override) {
                throw ValidationException::withMessages([
                    'override' => "{$day->format('D, M j')} is marked {$level->label()}. Tick \"Accept anyway\" if the team can still take this job.",
                ]);
            }

            $technician = $technicianId ? $this->assignableUser($technicianId) : null;
            $old = $this->snapshot($booking);

            $booking->scheduled_date = $day;
            $booking->scheduled_time = $time;
            $booking->confirmed_by = $admin->user_id;

            $this->transition($booking, $technician ? BookingStatus::Scheduled : BookingStatus::Confirmed);
            $booking->save();

            if ($technician) {
                $booking->technicians()->sync([$technician->user_id => ['assigned_at' => now()]]);
            }

            ActivityLogger::log('booking.confirmed', 'bookings', $booking->booking_id, $old, $this->snapshot($booking) + [
                'technician_id' => $technician?->user_id,
                'accepted_on_full_day' => in_array($level, [DayLevel::Full, DayLevel::Closed], true),
            ], $admin);

            return $booking;
        });
    }

    /** Change the date or time of a booking that is already on the schedule. */
    public function reschedule(Booking $booking, string $date, string $time, User $admin, bool $override = false): Booking
    {
        if (! in_array($booking->status, BookingStatus::open(), true) || $booking->status === BookingStatus::InProgress) {
            throw new BookingActionException('Only confirmed or scheduled bookings can be moved.');
        }

        return DB::transaction(function () use ($booking, $date, $time, $admin, $override) {
            $booking = $this->lock($booking);
            $day = CarbonImmutable::parse($date);
            $level = $this->availability->levelFor($booking->serviceType, $day, $booking->booking_id);

            if (in_array($level, [DayLevel::Full, DayLevel::Closed], true) && ! $override) {
                throw ValidationException::withMessages([
                    'override' => "{$day->format('D, M j')} is marked {$level->label()}. Tick \"Accept anyway\" to move the job there.",
                ]);
            }

            $old = $this->snapshot($booking);
            $booking->scheduled_date = $day;
            $booking->scheduled_time = $time;
            $booking->save();

            ActivityLogger::log('booking.rescheduled', 'bookings', $booking->booking_id, $old, $this->snapshot($booking), $admin);

            return $booking;
        });
    }

    public function waitlist(Booking $booking, User $admin): Booking
    {
        return $this->simpleTransition($booking, BookingStatus::Waitlisted, 'booking.waitlisted', $admin);
    }

    public function decline(Booking $booking, string $reason, User $admin): Booking
    {
        return $this->simpleTransition($booking, BookingStatus::Declined, 'booking.declined', $admin, $reason);
    }

    /** Cancel by the shop (staff) or by the customer ($actor = null). No fee applies. */
    public function cancel(Booking $booking, ?string $reason, ?User $actor): Booking
    {
        if ($actor === null && ! $booking->status->customerCanCancel()) {
            throw new BookingActionException('This booking can no longer be cancelled online. Please call the shop.');
        }

        $note = $reason ?: ($actor === null ? 'Cancelled by the customer online.' : null);

        return $this->simpleTransition($booking, BookingStatus::Cancelled, 'booking.cancelled', $actor, $note);
    }

    /** Assign (or change) the technician. A confirmed booking becomes Scheduled. */
    public function assign(Booking $booking, int $technicianId, User $admin): Booking
    {
        return DB::transaction(function () use ($booking, $technicianId, $admin) {
            $booking = $this->lock($booking);

            if (! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Scheduled, BookingStatus::Delayed], true)) {
                throw new BookingActionException('Confirm the request and set a time before assigning a technician.');
            }

            $technician = $this->assignableUser($technicianId);
            $previous = $booking->technicians()->pluck('users.user_id')->all();

            $booking->technicians()->sync([$technician->user_id => ['assigned_at' => now()]]);

            if ($booking->status === BookingStatus::Confirmed) {
                $this->transition($booking, BookingStatus::Scheduled);
                $booking->save();
            }

            ActivityLogger::log('booking.assigned', 'bookings', $booking->booking_id,
                ['technician_ids' => $previous],
                ['technician_ids' => [$technician->user_id], 'status' => $booking->status],
                $admin,
            );

            return $booking;
        });
    }

    /** The technician starts the job on site. */
    public function start(Booking $booking, User $technician): Booking
    {
        return DB::transaction(function () use ($booking, $technician) {
            $booking = $this->lock($booking);
            $this->transition($booking, BookingStatus::InProgress);
            $booking->save();

            JobReport::firstOrCreate(['booking_id' => $booking->booking_id])
                ->fill(['started_at' => now()])
                ->save();

            ActivityLogger::log('job.started', 'jobs', $booking->booking_id, null, ['status' => $booking->status], $technician);

            return $booking;
        });
    }

    public function transition(Booking $booking, BookingStatus $next): void
    {
        if (! $booking->status->canTransitionTo($next)) {
            throw new BookingActionException(
                "A booking that is {$booking->status->label()} cannot be changed to {$next->label()}."
            );
        }

        $booking->status = $next;
    }

    private function simpleTransition(Booking $booking, BookingStatus $next, string $action, ?User $actor, ?string $note = null): Booking
    {
        return DB::transaction(function () use ($booking, $next, $action, $actor, $note) {
            $booking = $this->lock($booking);
            $old = $this->snapshot($booking);

            $this->transition($booking, $next);

            if ($note !== null) {
                $booking->admin_note = $note;
            }

            $booking->save();

            ActivityLogger::log($action, 'bookings', $booking->booking_id, $old, $this->snapshot($booking), $actor);

            return $booking;
        });
    }

    /** Re-read the booking with a row lock (SELECT ... FOR UPDATE) inside the transaction. */
    private function lock(Booking $booking): Booking
    {
        return Booking::query()->with('serviceType')->lockForUpdate()->findOrFail($booking->booking_id);
    }

    private function assignableUser(int $userId): User
    {
        $user = User::query()->active()->whereIn('role', [UserRole::Technician, UserRole::Admin])->find($userId);

        if (! $user) {
            throw new BookingActionException('That staff member is not active and cannot be assigned.');
        }

        return $user;
    }

    private function snapshot(Booking $booking): array
    {
        return [
            'status' => $booking->status,
            'scheduled_date' => $booking->scheduled_date?->format('Y-m-d'),
            'scheduled_time' => $booking->scheduled_time,
            'admin_note' => $booking->admin_note,
        ];
    }
}
