<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\DayLevel;
use App\Enums\GuideUnit;
use App\Models\DayStatus;
use App\Models\ServiceType;
use App\Support\BookingWindow;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Whether each day takes requests (business rule "Day availability", Table 5.2; logic in Table 6.3).
 *
 * For every service and day:
 *   the Administrator marked the day          -> that mark (Available or Not available)
 *   the shop takes no bookings on that weekday -> Not available
 *   confirmed load >= the daily guide          -> Full (requests go on the waiting list)
 *   otherwise                                  -> Open
 *
 * The daily guide is rough: about 5 houses for cleaning, about 5 units for installation. A mark for
 * one service wins over a mark for all services. The whole range is computed with two queries, no
 * matter how many days are shown.
 *
 * A booking with several services (booking_services) counts once in each of them,
 * with that service's own number of units.
 */
class AvailabilityService
{
    /**
     * @param  Collection<int, ServiceType>  $services
     * @return array<int, array<string, array{level: DayLevel, load: int, guide: ?int, note: ?string, overridden: bool}>>
     */
    public function range(CarbonImmutable $from, CarbonImmutable $to, Collection $services, ?int $excludeBookingId = null): array
    {
        $loads = $this->loads($from, $to, $excludeBookingId);
        $overrides = $this->overrides($from, $to);
        $openWeekdays = BookingWindow::openWeekdays();
        $result = [];

        foreach ($services as $service) {
            foreach (CarbonPeriod::create($from, $to) as $day) {
                $date = $day->format('Y-m-d');
                $row = $loads[$service->service_type_id][$date] ?? ['jobs' => 0, 'units' => 0];
                $load = $service->guide_unit === GuideUnit::Units ? $row['units'] : $row['jobs'];

                $override = $overrides[$date][$service->service_type_id] ?? $overrides[$date]['all'] ?? null;
                $level = match (true) {
                    $override !== null => $override->status,
                    ! in_array($day->isoWeekday(), $openWeekdays, true) => DayLevel::Closed,
                    default => $this->compute($service->daily_guide, $load),
                };

                $result[$service->service_type_id][$date] = [
                    'level' => $level,
                    'load' => $load,
                    'guide' => $service->daily_guide,
                    'note' => $override?->note,
                    'overridden' => $override !== null,
                ];
            }
        }

        return $result;
    }

    /**
     * The level of one day for a booking with these services: as limited as its fullest service.
     *
     * @param  Collection<int, ServiceType>  $services
     */
    public function levelFor(Collection $services, CarbonImmutable $date, ?int $excludeBookingId = null): DayLevel
    {
        return DayLevel::worst(...array_column($this->daysFor($services, $date, $excludeBookingId), 'level'));
    }

    /**
     * One day for each of these services, keyed by service id.
     *
     * @param  Collection<int, ServiceType>  $services
     * @return array<int, array{level: DayLevel, load: int, guide: ?int, note: ?string, overridden: bool}>
     */
    public function daysFor(Collection $services, CarbonImmutable $date, ?int $excludeBookingId = null): array
    {
        $day = $date->format('Y-m-d');

        return array_map(fn (array $days): array => $days[$day], $this->range($date, $date, $services, $excludeBookingId));
    }

    /**
     * Data for the customer day strip: one entry per day per active service.
     * Only the level is exposed publicly, never booking counts or notes.
     *
     * @return array<int, list<array{date: string, level: string, label: string}>>
     */
    public function publicCalendar(CarbonImmutable $from, int $days, Collection $services): array
    {
        $range = $this->range($from, $from->addDays($days - 1), $services);
        $out = [];

        foreach ($range as $serviceId => $daysOfService) {
            foreach ($daysOfService as $date => $info) {
                $out[$serviceId][] = [
                    'date' => $date,
                    'level' => $info['level']->value,
                    'label' => $info['level']->label(),
                ];
            }
        }

        return $out;
    }

    /** Full once the confirmed load reaches the daily guide; no guide means no limit. */
    public function compute(?int $guide, int $load): DayLevel
    {
        return $guide !== null && $guide > 0 && $load >= $guide ? DayLevel::Full : DayLevel::Open;
    }

    /** @return array<int, array<string, array{jobs: int, units: int}>> */
    private function loads(CarbonImmutable $from, CarbonImmutable $to, ?int $excludeBookingId): array
    {
        // One row per service of a booking; a booking appears at most once per service (unique key).
        $rows = DB::table('booking_services')
            ->join('bookings', 'bookings.booking_id', '=', 'booking_services.booking_id')
            ->selectRaw('booking_services.service_type_id, bookings.scheduled_date, count(*) as jobs, coalesce(sum(booking_services.units_count), 0) as units')
            ->whereIn('bookings.status', array_map(fn (BookingStatus $status): string => $status->value, BookingStatus::occupying()))
            ->whereBetween('bookings.scheduled_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->when($excludeBookingId, fn ($q) => $q->where('bookings.booking_id', '!=', $excludeBookingId))
            ->groupBy('booking_services.service_type_id', 'bookings.scheduled_date')
            ->get();

        $loads = [];

        foreach ($rows as $row) {
            $loads[(int) $row->service_type_id][substr((string) $row->scheduled_date, 0, 10)] = [
                'jobs' => (int) $row->jobs,
                'units' => (int) $row->units,
            ];
        }

        return $loads;
    }

    /** @return array<string, array<int|string, DayStatus>> */
    private function overrides(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $map = [];

        DayStatus::query()
            ->whereBetween('status_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->orderBy('day_status_id')
            ->get()
            ->each(function (DayStatus $status) use (&$map) {
                $map[$status->status_date->format('Y-m-d')][$status->service_type_id ?? 'all'] = $status;
            });

        return $map;
    }
}
