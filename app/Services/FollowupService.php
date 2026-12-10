<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\DayLevel;
use App\Enums\FollowupReason;
use App\Enums\FollowupStatus;
use App\Enums\WarrantyStatus;
use App\Models\AcUnit;
use App\Models\Booking;
use App\Models\Followup;
use App\Models\ServiceType;
use App\Models\User;
use App\Models\Warranty;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Follow-up call list (S11, feature F4). Built from the records every time it is opened (and each
 * night): aircons due for their cleaning, warranties about to end, and waiting-list requests whose
 * day now has room. Calls nobody handled that no longer apply drop off; handled ones stay as history.
 */
class FollowupService
{
    /** Booking statuses that mean the customer is already coming back (no call needed). */
    private const COMING = [BookingStatus::Pending, BookingStatus::Waitlisted, BookingStatus::Confirmed, BookingStatus::Scheduled, BookingStatus::Delayed, BookingStatus::InProgress];

    public function __construct(private readonly AvailabilityService $availability) {}

    /** Bring the list up to date. Safe to run any time: the same call is never added twice. */
    public function refresh(?CarbonImmutable $today = null): void
    {
        $today ??= CarbonImmutable::today();
        $candidates = $this->cleaningsDue($today)->merge($this->warrantiesEnding($today))->merge($this->waitingListRoom($today));

        DB::transaction(function () use ($candidates) {
            $current = [];

            foreach ($candidates as $candidate) {
                $current[] = Followup::query()->firstOrCreate($candidate, ['status' => FollowupStatus::Pending])->followup_id;
            }

            Followup::query()->where('status', FollowupStatus::Pending)->whereNotIn('followup_id', $current)->delete();
        });
    }

    public function handle(Followup $followup, FollowupStatus $status, User $admin): void
    {
        $followup->update(['status' => $status, 'handled_by' => $admin->user_id, 'handled_at' => now()]);

        ActivityLogger::log('followup.'.$status->value, 'bookings', $followup->followup_id, null, [
            'reason' => $followup->reason,
            'unit_id' => $followup->unit_id,
            'booking_id' => $followup->booking_id,
        ], $admin);
    }

    /** Aircons whose last cleaning (or installation) was a year ago, unless the owner is already booked. */
    private function cleaningsDue(CarbonImmutable $today): Collection
    {
        $cleaning = ServiceType::query()->get()->filter(fn (ServiceType $service): bool => $service->icon() === 'sparkles')->modelKeys();
        $months = (int) config('cooltek.followups.cleaning_every_months');
        $horizon = $today->addDays((int) config('cooltek.followups.days_ahead'));

        $lastCleaned = DB::table('bookings')
            ->join('booking_services', 'booking_services.booking_id', '=', 'bookings.booking_id')
            ->whereIn('booking_services.service_type_id', $cleaning)
            ->where('bookings.status', BookingStatus::Completed->value)
            ->whereNotNull('bookings.unit_id')
            ->groupBy('bookings.unit_id')
            ->selectRaw('bookings.unit_id, max(bookings.scheduled_date) as last_cleaned')
            ->pluck('last_cleaned', 'unit_id');

        $coming = Booking::query()->status(...self::COMING)->distinct()->pluck('customer_id')->flip();

        return AcUnit::query()
            ->with('customer:customer_id,contact_hash')
            ->get()
            // Only customers who can still be called (an erased customer has no number) and are not already booked.
            ->filter(fn (AcUnit $unit): bool => $unit->customer?->contact_hash !== null && ! $coming->has($unit->customer_id))
            ->map(function (AcUnit $unit) use ($lastCleaned, $months, $cleaning): ?array {
                // The latest of: a cleaning done through Cooltek, a cleaning from the imported logbook.
                $dates = array_filter([
                    isset($lastCleaned[$unit->unit_id]) ? CarbonImmutable::parse($lastCleaned[$unit->unit_id]) : null,
                    in_array($unit->last_service_type_id, $cleaning, false) ? $unit->last_service_date : null,
                ]);
                $from = $dates !== [] ? max($dates) : $unit->install_date;

                return $from ? ['reason' => FollowupReason::YearlyCleaning->value, 'unit_id' => $unit->unit_id, 'booking_id' => null, 'due_date' => $from->addMonthsNoOverflow($months)->toDateString()] : null;
            })
            ->filter(fn (?array $candidate): bool => $candidate !== null && $candidate['due_date'] <= $horizon->toDateString())
            ->values();
    }

    /** Warranties that end within the next two weeks: a check-up while they still cover. */
    private function warrantiesEnding(CarbonImmutable $today): Collection
    {
        return Warranty::query()
            ->where('status', WarrantyStatus::Active)
            ->whereBetween('end_date', [$today->toDateString(), $today->addDays((int) config('cooltek.followups.warranty_days'))->toDateString()])
            ->whereHas('unit.customer', fn ($query) => $query->whereNotNull('contact_hash'))
            ->get()
            ->unique('unit_id')
            ->map(fn (Warranty $warranty): array => ['reason' => FollowupReason::WarrantyEnding->value, 'unit_id' => $warranty->unit_id, 'booking_id' => null, 'due_date' => $warranty->end_date->toDateString()])
            ->values();
    }

    /** Waiting-list requests whose day is no longer full: they can now be offered the day. */
    private function waitingListRoom(CarbonImmutable $today): Collection
    {
        return Booking::query()
            ->status(BookingStatus::Waitlisted)
            ->where('preferred_date', '>=', $today->toDateString())
            ->with('services')
            ->get()
            ->filter(fn (Booking $booking): bool => ! in_array($this->availability->levelFor($booking->services, $booking->preferred_date, $booking->booking_id), [DayLevel::Full, DayLevel::Closed], true))
            ->map(fn (Booking $booking): array => ['reason' => FollowupReason::WaitlistSlot->value, 'unit_id' => null, 'booking_id' => $booking->booking_id, 'due_date' => $booking->preferred_date->toDateString()])
            ->values();
    }
}
