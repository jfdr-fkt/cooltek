<?php

namespace App\Services;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\DayLevel;
use App\Enums\UserRole;
use App\Exceptions\BookingActionException;
use App\Models\AcUnit;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\JobReport;
use App\Models\ServiceType;
use App\Models\User;
use App\Support\MapPin;
use App\Support\ReferenceCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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
    /**
     * Two jobs of the same person that start closer together than this are taken to clash: a job has
     * no set length, and most take one to two hours with the travel.
     */
    public const CLASH_MINUTES = 120;

    public function __construct(private readonly AvailabilityService $availability) {}

    /**
     * Save a new request from the booking page (or one entered by staff from a call
     * or Messenger). One request can hold several services, each with its own units;
     * the day is as busy as the busiest of them. A request for a Full day is saved as Waitlisted.
     *
     * A request made from an aircon's QR sticker ($unit) is put on that unit only when the mobile
     * number is the unit owner's. Nothing the customer sees depends on it, so the sticker cannot be
     * used to find out whose number it is.
     *
     * @param  array{services: array<int, int>, area_id: int, barangay_id?: ?int, preferred_date: string, full_name: string, contact_number: string, service_address: string, location_pin?: ?string, problem_description?: ?string}  $data  services is [service_type_id => units]
     */
    public function createRequest(array $data, BookingSource $source, ?User $staff = null, ?AcUnit $unit = null): Booking
    {
        $services = ServiceType::whereKey(array_keys($data['services']))->orderBy('service_type_id')->get();

        if ($services->isEmpty() || $services->count() !== count($data['services'])) {
            throw ValidationException::withMessages(['services' => __('Pick at least one service.')]);
        }

        $date = CarbonImmutable::parse($data['preferred_date']);
        $level = $this->availability->levelFor($services, $date);

        if ($level === DayLevel::Closed && $staff === null) {
            throw ValidationException::withMessages([
                'preferred_date' => __('That day is not available. Please pick another day.'),
            ]);
        }

        return DB::transaction(function () use ($data, $services, $source, $staff, $level, $unit) {
            $booking = new Booking([
                'service_type_id' => $services->first()->service_type_id,
                'area_id' => $data['area_id'],
                'barangay_id' => $data['barangay_id'] ?? null,
                'source' => $source,
                'service_address' => $data['service_address'],
                'location_pin' => $data['location_pin'] ?? null,
                'preferred_date' => $data['preferred_date'],
                'units_count' => array_sum($data['services']),
                'problem_description' => $data['problem_description'] ?? null,
            ]);

            // A returning customer is matched by phone number. Their saved name and
            // address are never overwritten by an anonymous form.
            $customer = Customer::findByPhone($data['contact_number']) ?? Customer::create([
                'area_id' => $data['area_id'],
                'full_name' => $data['full_name'],
                'contact_number' => $data['contact_number'],
                'address' => $booking->fullAddress(),
            ]);

            $booking->customer_id = $customer->customer_id;
            $booking->unit_id = $unit !== null && (int) $unit->customer_id === $customer->customer_id ? $unit->unit_id : null;
            $booking->status = $level === DayLevel::Full ? BookingStatus::Waitlisted : BookingStatus::Pending;
            $booking->reference_code = ReferenceCode::generate(
                'CT',
                fn (string $code) => Booking::where('reference_code', $code)->exists(),
            );
            $booking->save();

            $booking->services()->attach(array_map(fn (int $units): array => ['units_count' => $units], $data['services']));

            ActivityLogger::log('booking.requested', 'bookings', $booking->booking_id, null, [
                'reference_code' => $booking->reference_code,
                'status' => $booking->status,
                'source' => $source,
                'services' => $data['services'],
                'preferred_date' => $booking->preferred_date,
                'unit_id' => $booking->unit_id,
            ], $staff);

            return $booking;
        });
    }

    /**
     * Confirm a request and set its date and time. If the day is Full or Closed, or a technician
     * already has a job close to that time, the Administrator must tick "accept anyway" ($override),
     * because the final decision stays with the manager (workload depends on the unit, the issue
     * and the situation; two jobs next door can both be done).
     *
     * @param  list<int>  $technicianIds  the crew; empty to decide later
     */
    public function confirm(Booking $booking, string $date, string $time, array $technicianIds, User $admin, bool $override = false): Booking
    {
        return DB::transaction(function () use ($booking, $date, $time, $technicianIds, $admin, $override) {
            $booking = $this->lock($booking);
            $day = CarbonImmutable::parse($date);
            $level = $this->availability->levelFor($booking->services, $day, $booking->booking_id);
            $crew = $this->assignableUsers($technicianIds);
            $clashes = $this->crewClashes($booking, $day, $time, $crew);

            if (($level->needsOverride() || $clashes !== []) && ! $override) {
                throw ValidationException::withMessages(['override' => implode(' ', array_filter([
                    $level->needsOverride() ? __(':day is marked :level. Tick "Accept anyway" if the team can still take this job.', ['day' => $day->translatedFormat('D, M j'), 'level' => $level->label()]) : null,
                    ...$clashes,
                    $clashes !== [] ? __('Tick "Accept anyway" if they can do both.') : null,
                ]))]);
            }

            $old = $this->snapshot($booking);

            $booking->scheduled_date = $day;
            $booking->scheduled_time = $time;
            $booking->confirmed_by = $admin->user_id;

            $this->transition($booking, $crew === [] ? BookingStatus::Confirmed : BookingStatus::Scheduled);
            $booking->save();

            if ($crew !== []) {
                $this->syncCrew($booking, $crew);
            }

            ActivityLogger::log('booking.confirmed', 'bookings', $booking->booking_id, $old, $this->snapshot($booking) + [
                'technician_ids' => $crew,
                'accepted_on_full_day' => $level->needsOverride(),
                'accepted_with_crew_clash' => $clashes !== [],
            ], $admin);

            return $booking;
        });
    }

    /** Change the date or time of a booking that is already on the schedule (same checks as confirm). */
    public function reschedule(Booking $booking, string $date, string $time, User $admin, bool $override = false): Booking
    {
        if (! in_array($booking->status, BookingStatus::open(), true) || $booking->status === BookingStatus::InProgress) {
            throw new BookingActionException(__('Only confirmed or scheduled bookings can be moved.'));
        }

        return DB::transaction(function () use ($booking, $date, $time, $admin, $override) {
            $booking = $this->lock($booking);
            $day = CarbonImmutable::parse($date);
            $level = $this->availability->levelFor($booking->services, $day, $booking->booking_id);
            $crew = array_map('intval', $booking->technicians()->pluck('users.user_id')->all());
            $clashes = $this->crewClashes($booking, $day, $time, $crew);

            if (($level->needsOverride() || $clashes !== []) && ! $override) {
                throw ValidationException::withMessages(['override' => implode(' ', array_filter([
                    $level->needsOverride() ? __(':day is marked :level. Tick "Move it anyway" to move the job there.', ['day' => $day->translatedFormat('D, M j'), 'level' => $level->label()]) : null,
                    ...$clashes,
                    $clashes !== [] ? __('Tick "Move it anyway" if they can do both.') : null,
                ]))]);
            }

            $old = $this->snapshot($booking);
            $booking->scheduled_date = $day;
            $booking->scheduled_time = $time;
            $booking->save();

            ActivityLogger::log('booking.rescheduled', 'bookings', $booking->booking_id, $old, $this->snapshot($booking) + [
                'moved_onto_crew_clash' => $clashes !== [],
            ], $admin);

            return $booking;
        });
    }

    /**
     * Set, move or remove ($pin = null) the map pin of a booking that is still to be done. The log
     * records that the pin changed, never where it is (the place is personal data).
     */
    public function setPin(Booking $booking, ?MapPin $pin, User $admin): Booking
    {
        return DB::transaction(function () use ($booking, $pin, $admin) {
            $booking = $this->lock($booking);

            if ($booking->status->isFinal()) {
                throw new BookingActionException(__('This booking is closed, so its map pin can no longer be changed.'));
            }

            $hadPin = $booking->pin() !== null;
            $booking->location_pin = $pin?->toStored();
            $booking->save();

            ActivityLogger::log('booking.pin_changed', 'bookings', $booking->booking_id, ['pinned' => $hadPin], ['pinned' => $pin !== null], $admin);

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
            throw new BookingActionException(__('This booking can no longer be cancelled online. Please call the shop.'));
        }

        $note = $reason ?: ($actor === null ? 'Cancelled by the customer online.' : null);

        return $this->simpleTransition($booking, BookingStatus::Cancelled, 'booking.cancelled', $actor, $note);
    }

    /**
     * Set (or change) the crew: one technician or several working the job together. Each of
     * them sees the job and can work on it. A confirmed booking becomes Scheduled. Someone who
     * already has a job close to this one's time needs "assign anyway" ($override).
     *
     * @param  list<int>  $technicianIds
     */
    public function assign(Booking $booking, array $technicianIds, User $admin, bool $override = false): Booking
    {
        return DB::transaction(function () use ($booking, $technicianIds, $admin, $override) {
            $booking = $this->lock($booking);

            if (! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Scheduled, BookingStatus::Delayed], true)) {
                throw new BookingActionException(__('Confirm the request and set a time before assigning a technician.'));
            }

            $crew = $this->assignableUsers($technicianIds);

            if ($crew === []) {
                throw new BookingActionException(__('Pick at least one technician.'));
            }

            $previous = array_map('intval', $booking->technicians()->pluck('users.user_id')->all());
            // Only the people being added: someone already on the job was checked when added.
            $clashes = $booking->scheduled_date && $booking->scheduled_time
                ? $this->crewClashes($booking, $booking->scheduled_date->toImmutable(), $booking->scheduled_time, array_values(array_diff($crew, $previous)))
                : [];

            if ($clashes !== [] && ! $override) {
                throw ValidationException::withMessages(['crew_clash' => implode(' ', [...$clashes, __('Tick "Assign anyway" if they can do both.')])]);
            }

            $this->syncCrew($booking, $crew);

            if ($booking->status === BookingStatus::Confirmed) {
                $this->transition($booking, BookingStatus::Scheduled);
                $booking->save();
            }

            ActivityLogger::log('booking.assigned', 'bookings', $booking->booking_id,
                ['technician_ids' => $previous],
                ['technician_ids' => $crew, 'status' => $booking->status, 'assigned_with_crew_clash' => $clashes !== []],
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
                __('A booking that is :from cannot be changed to :to.', ['from' => $booking->status->label(), 'to' => $next->label()])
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
        return Booking::query()->with('services')->lockForUpdate()->findOrFail($booking->booking_id);
    }

    /**
     * The ids of the crew, after checking that each one is an active technician or administrator.
     *
     * @param  list<int>  $userIds
     * @return list<int>
     */
    private function assignableUsers(array $userIds): array
    {
        $wanted = array_values(array_unique($userIds));

        if ($wanted === []) {
            return [];
        }

        $found = array_map('intval', User::query()->active()->whereIn('role', [UserRole::Technician, UserRole::Admin])->whereKey($wanted)->pluck('user_id')->all());

        if (count($found) !== count($wanted)) {
            throw new BookingActionException(__('That staff member is not active and cannot be assigned.'));
        }

        sort($found);

        return $found;
    }

    /**
     * The crew's other open jobs that day starting less than CLASH_MINUTES from $time, one line
     * per person and job, e.g. "Jose Reyes already has a job at 9:00 AM that day (CT-7K2P9Q)."
     *
     * @param  list<int>  $crew
     * @return list<string>
     */
    private function crewClashes(Booking $booking, CarbonImmutable $day, string $time, array $crew): array
    {
        if ($crew === []) {
            return [];
        }

        $others = Booking::query()
            ->whereKeyNot($booking->booking_id)
            ->whereIn('status', BookingStatus::open())
            ->whereDate('scheduled_date', $day->toDateString())
            ->whereNotNull('scheduled_time')
            ->whereHas('technicians', fn (Builder $query) => $query->whereIn('users.user_id', $crew))
            ->with(['technicians' => fn (BelongsToMany $query) => $query->whereIn('users.user_id', $crew)->orderBy('full_name')])
            ->orderBy('scheduled_time')
            ->get();

        $lines = [];
        foreach ($others as $other) {
            if (abs($this->minutesOfDay($other->scheduled_time) - $this->minutesOfDay($time)) >= self::CLASH_MINUTES) {
                continue;
            }

            foreach ($other->technicians as $person) {
                $lines[] = __(':name already has a job at :time that day (:code).', [
                    'name' => $person->full_name,
                    'time' => $other->timeLabel(),
                    'code' => $other->reference_code,
                ]);
            }
        }

        return $lines;
    }

    /** "09:30" -> 570. */
    private function minutesOfDay(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }

    /**
     * Puts exactly this crew on the job. Those already on it keep the time they were assigned.
     *
     * @param  list<int>  $crew
     */
    private function syncCrew(Booking $booking, array $crew): void
    {
        $current = array_map('intval', $booking->technicians()->pluck('users.user_id')->all());
        $assignedAt = now();

        $booking->technicians()->sync(
            collect($crew)->mapWithKeys(fn (int $id): array => [$id => in_array($id, $current, true) ? [] : ['assigned_at' => $assignedAt]])->all(),
        );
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
