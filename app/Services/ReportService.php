<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\RecordStatus;
use App\Models\Booking;
use App\Models\ServiceType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Reports (feature F7, S12): what the shop did over a date range. Completed jobs count on the day
 * they were done; earnings are what customers paid (the job report's amount paid). Each number is
 * compared with the period of the same length just before.
 */
class ReportService
{
    /**
     * @return array{
     *     from: CarbonImmutable, to: CarbonImmutable,
     *     jobs: int, earnings: float, requests: int, cancelled: int, averagePrice: ?float,
     *     previous: array{jobs: int, earnings: float},
     *     byService: list<array{label: string, jobs: int, units: int}>,
     *     timeline: array{step: string, points: list<array{label: string, short: string, jobs: int}>},
     *     byPayment: list<array{label: string, amount: float, jobs: int}>,
     *     byTown: list<array{label: string, jobs: int, earnings: float}>,
     *     byTechnician: list<array{label: string, jobs: int}>,
     * }
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $jobs = $this->completed($from, $to);
        $days = (int) $from->diffInDays($to) + 1;
        $previous = $this->completed($from->subDays($days), $from->subDay());

        $paid = $jobs->filter(fn (Booking $job): bool => $job->report?->amount_paid !== null);

        return [
            'from' => $from,
            'to' => $to,
            'jobs' => $jobs->count(),
            'earnings' => $this->earnings($jobs),
            'requests' => Booking::query()->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->count(),
            'cancelled' => Booking::query()->status(BookingStatus::Cancelled, BookingStatus::Declined)->whereBetween('preferred_date', [$from->toDateString(), $to->toDateString()])->count(),
            'averagePrice' => $paid->isEmpty() ? null : round($this->earnings($paid) / $paid->count(), 2),
            'previous' => ['jobs' => $previous->count(), 'earnings' => $this->earnings($previous)],
            'byService' => $this->byService($jobs),
            'timeline' => $this->timeline($jobs, $from, $to),
            'byPayment' => $this->byPayment($jobs),
            'byTown' => $jobs->groupBy(fn (Booking $job): string => $job->area->area_name)
                ->map(fn (Collection $group, string $town): array => ['label' => $town, 'jobs' => $group->count(), 'earnings' => $this->earnings($group)])
                ->sortByDesc('jobs')->values()->all(),
            'byTechnician' => $jobs->flatMap(fn (Booking $job) => $job->technicians)
                ->groupBy('user_id')
                ->map(fn (Collection $group): array => ['label' => $group->first()->full_name, 'jobs' => $group->count()])
                ->sortByDesc('jobs')->values()->all(),
        ];
    }

    /**
     * The completed jobs of the range, one row each, for the CSV file. No phone numbers or addresses.
     *
     * @return list<list<string>>
     */
    public function rows(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->completed($from, $to)->map(fn (Booking $job): array => [
            $job->scheduled_date->format('Y-m-d'),
            $job->reference_code,
            $job->customer->full_name,
            $job->area->area_name,
            $job->servicesLabel(),
            $job->technicians->pluck('full_name')->join(', '),
            $job->report?->assessed_price ?? '',
            $job->report?->amount_paid ?? '',
            $job->report?->payment_method?->label() ?? '',
        ])->all();
    }

    /** @return Collection<int, Booking> */
    private function completed(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Booking::query()
            ->status(BookingStatus::Completed)
            ->whereBetween('scheduled_date', [$from->toDateString(), $to->toDateString()])
            ->with(['services', 'area:area_id,area_name', 'customer:customer_id,full_name', 'technicians:user_id,full_name', 'report'])
            ->orderBy('scheduled_date')
            ->orderBy('booking_id')
            ->get();
    }

    /** @param  Collection<int, Booking>  $jobs */
    private function earnings(Collection $jobs): float
    {
        return round((float) $jobs->sum(fn (Booking $job): float => (float) ($job->report?->amount_paid ?? 0)), 2);
    }

    /**
     * Every active service, even with no jobs, so a quiet service shows as zero rather than vanishing.
     *
     * @param  Collection<int, Booking>  $jobs
     */
    private function byService(Collection $jobs): array
    {
        return ServiceType::query()->orderBy('service_type_id')->get()
            ->map(function (ServiceType $service) use ($jobs): array {
                $lines = $jobs->map(fn (Booking $job) => $job->services->firstWhere('service_type_id', $service->service_type_id))->filter();

                return [
                    'label' => $service->type_name,
                    'jobs' => $lines->count(),
                    'units' => (int) $lines->sum(fn (ServiceType $line) => $line->pivot->units_count),
                    'active' => $service->status === RecordStatus::Active,
                ];
            })
            // A service switched off still shows if it had jobs in the range.
            ->filter(fn (array $row): bool => $row['active'] || $row['jobs'] > 0)
            ->map(fn (array $row): array => ['label' => $row['label'], 'jobs' => $row['jobs'], 'units' => $row['units']])
            ->values()->all();
    }

    /**
     * Completed jobs per day for a month or less, per week up to about four months, else per month.
     *
     * @param  Collection<int, Booking>  $jobs
     */
    private function timeline(Collection $jobs, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = (int) $from->diffInDays($to) + 1;
        $step = $days <= 31 ? 'day' : ($days <= 120 ? 'week' : 'month');

        $bucket = fn (CarbonImmutable $date): CarbonImmutable => match ($step) {
            'day' => $date->startOfDay(),
            'week' => $date->startOfWeek(CarbonImmutable::MONDAY),
            'month' => $date->startOfMonth(),
        };
        $counts = $jobs->countBy(fn (Booking $job): string => $bucket($job->scheduled_date)->toDateString());

        $points = [];
        for ($at = $bucket($from); $at->lte($to); $at = match ($step) {
            'day' => $at->addDay(), 'week' => $at->addWeek(), 'month' => $at->addMonthNoOverflow()
        }) {
            $points[] = [
                'label' => match ($step) {
                    'day' => $at->translatedFormat('D, M j'),
                    'week' => __('Week of :day', ['day' => $at->translatedFormat('M j')]),
                    'month' => $at->translatedFormat('F Y'),
                },
                'short' => $step === 'month' ? $at->translatedFormat('M') : $at->translatedFormat('M j'),
                'jobs' => (int) ($counts[$at->toDateString()] ?? 0),
            ];
        }

        return ['step' => $step, 'points' => $points];
    }

    /** @param  Collection<int, Booking>  $jobs */
    private function byPayment(Collection $jobs): array
    {
        return array_map(function (PaymentMethod $method) use ($jobs): array {
            $paidThisWay = $jobs->filter(fn (Booking $job): bool => $job->report?->payment_method === $method);

            return ['label' => $method->label(), 'amount' => $this->earnings($paidThisWay), 'jobs' => $paidThisWay->count()];
        }, PaymentMethod::cases());
    }
}
