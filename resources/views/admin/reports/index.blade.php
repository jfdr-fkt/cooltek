@extends('layouts.staff')

@section('title', __('Reports'))
@section('wide', true)

@php
    $r = $report;
    $peso = fn (float $amount): string => '₱'.number_format($amount, 0);
    $days = (int) $r['from']->diffInDays($r['to']) + 1;
    $period = trans_choice(':count day|:count days', $days, ['count' => $days]);
    $range = $r['from']->isSameYear($r['to'])
        ? __(':from to :to', ['from' => $r['from']->translatedFormat('M j'), 'to' => $r['to']->translatedFormat('M j, Y')])
        : __(':from to :to', ['from' => $r['from']->translatedFormat('M j, Y'), 'to' => $r['to']->translatedFormat('M j, Y')]);
    // "+3 vs the 10 days before": the arrow and the words carry the direction, the colour only repeats it.
    $delta = function (float $now, float $before, bool $money = false) use ($peso, $period): array {
        $change = $now - $before;
        $amount = $money ? $peso(abs($change)) : number_format(abs($change));

        return match (true) {
            $change > 0 => ['▲ '.__(':amount more than the :period before', ['amount' => $amount, 'period' => $period]), 'stat-delta-up'],
            $change < 0 => ['▼ '.__(':amount fewer than the :period before', ['amount' => $amount, 'period' => $period]), 'stat-delta-down'],
            default => [__('Same as the :period before', ['period' => $period]), 'text-slate-600'],
        };
    };
    [$jobsDelta, $jobsTone] = $delta($r['jobs'], $r['previous']['jobs']);
    [$earnDelta, $earnTone] = $delta($r['earnings'], $r['previous']['earnings'], money: true);
    $points = array_map(fn (array $p): array => ['label' => $p['label'], 'short' => $p['short'], 'value' => $p['jobs']], $r['timeline']['points']);
    $busiest = collect($points)->sortByDesc('value')->first();
    $query = ['from' => $r['from']->toDateString(), 'to' => $r['to']->toDateString()];
    $stepTitle = match ($r['timeline']['step']) {
        'month' => __('Jobs done per month'),
        'week' => __('Jobs done per week'),
        default => __('Jobs done per day'),
    };
@endphp

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">{{ __('Reports') }}</h1>
            <p class="mt-1 text-slate-600">{{ $range }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.reports.export', $query) }}" class="btn btn-secondary btn-sm" download><x-icon name="download" class="h-5 w-5" /> {{ __('CSV') }}</a>
            <button type="button" class="btn btn-secondary btn-sm js-only" data-print><x-icon name="printer" class="h-5 w-5" /> {{ __('Print or PDF') }}</button>
        </div>
    </div>

    {{-- Range: quick picks, or any two dates (up to a year). --}}
    <form method="GET" action="{{ route('admin.reports') }}" class="card mt-4 flex flex-wrap items-end gap-3">
        <div>
            <label for="from" class="label">{{ __('From') }}</label>
            <input type="date" id="from" name="from" class="input" value="{{ $query['from'] }}" max="{{ now()->toDateString() }}">
        </div>
        <div>
            <label for="to" class="label">{{ __('To') }}</label>
            <input type="date" id="to" name="to" class="input" value="{{ $query['to'] }}">
            <x-field-error name="to" />
        </div>
        <button type="submit" class="btn btn-primary">{{ __('Show') }}</button>
        <div class="flex w-full flex-wrap gap-2 lg:ml-auto lg:w-auto">
            @foreach ($presets as $name => [$from, $to])
                @php($current = $from->toDateString() === $query['from'] && $to->toDateString() === $query['to'])
                <a href="{{ route('admin.reports', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}"
                   @class(['rounded-full px-3 py-1.5 text-sm font-medium ring-1 transition-colors', 'bg-brand-700 text-white ring-brand-700' => $current, 'text-slate-700 ring-line hover:bg-slate-100' => ! $current])
                   @if ($current) aria-current="true" @endif>{{ $name }}</a>
            @endforeach
        </div>
    </form>

    <div class="mt-4 space-y-4" data-print-area>
        <p class="hidden text-lg font-semibold print:block">{{ __('Cooltek report · :range', ['range' => $range]) }}</p>

        {{-- The headline numbers --}}
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="card">
                <p class="text-sm text-slate-600">{{ __('Jobs done') }}</p>
                <p class="mt-1 text-[1.75rem] leading-none font-semibold tabular-nums">{{ number_format($r['jobs']) }}</p>
                <p class="mt-2 text-sm {{ $jobsTone }}">{{ $jobsDelta }}</p>
            </div>
            <div class="card">
                <p class="text-sm text-slate-600">{{ __('Earnings') }}</p>
                <p class="mt-1 text-[1.75rem] leading-none font-semibold tabular-nums">{{ $peso($r['earnings']) }}</p>
                <p class="mt-2 text-sm {{ $earnTone }}">{{ $earnDelta }}</p>
            </div>
            <div class="card">
                <p class="text-sm text-slate-600">{{ __('New requests') }}</p>
                <p class="mt-1 text-[1.75rem] leading-none font-semibold tabular-nums">{{ number_format($r['requests']) }}</p>
                <p class="mt-2 text-sm text-slate-600">{{ __(':count cancelled or declined', ['count' => $r['cancelled']]) }}</p>
            </div>
            <div class="card">
                <p class="text-sm text-slate-600">{{ __('Average job') }}</p>
                <p class="mt-1 text-[1.75rem] leading-none font-semibold tabular-nums">{{ $r['averagePrice'] !== null ? $peso($r['averagePrice']) : '—' }}</p>
            </div>
        </div>

        <section class="card" aria-labelledby="timeline-heading">
            <h2 id="timeline-heading" class="font-semibold">{{ $stepTitle }}</h2>
            <x-column-chart :points="$points" :label="$stepTitle.', '.$range"
                            :summary="$busiest && $busiest['value'] > 0 ? __(':count jobs in all, busiest :busiest with :most.', ['count' => $r['jobs'], 'busiest' => $busiest['label'], 'most' => $busiest['value']]) : __(':count jobs in all.', ['count' => $r['jobs']])" />
            <details class="group mt-3 text-sm">
                <summary class="cursor-pointer font-medium text-brand-700">{{ __('Show as a table') }}</summary>
                <table class="mt-2 w-full text-left">
                    <thead><tr class="border-b border-line text-slate-600"><th class="py-1.5 font-medium">{{ ucfirst($r['timeline']['step']) }}</th><th class="py-1.5 text-right font-medium">{{ __('Jobs') }}</th></tr></thead>
                    <tbody>
                        @foreach ($points as $point)
                            <tr class="border-b border-line/60"><td class="py-1.5">{{ $point['label'] }}</td><td class="py-1.5 text-right tabular-nums">{{ $point['value'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </details>
        </section>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card" aria-labelledby="services-heading">
                <h2 id="services-heading" class="mb-3 font-semibold">{{ __('Jobs by service') }}</h2>
                <x-bar-list :label="__('Jobs by service')" :rows="array_map(fn ($s) => ['label' => $s['label'], 'value' => $s['jobs'], 'display' => trans_choice(':count job|:count jobs', $s['jobs'], ['count' => $s['jobs']])], $r['byService'])" />
                <table class="mt-4 w-full text-left text-sm">
                    <thead><tr class="border-b border-line text-slate-600"><th class="py-1.5 font-medium">{{ __('Service') }}</th><th class="py-1.5 text-right font-medium">{{ __('Jobs') }}</th><th class="py-1.5 text-right font-medium">{{ __('Units') }}</th></tr></thead>
                    <tbody>
                        @foreach ($r['byService'] as $row)
                            <tr class="border-b border-line/60"><td class="py-1.5">{{ $row['label'] }}</td><td class="py-1.5 text-right tabular-nums">{{ $row['jobs'] }}</td><td class="py-1.5 text-right tabular-nums">{{ $row['units'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            <section class="card" aria-labelledby="payments-heading">
                <h2 id="payments-heading" class="mb-3 font-semibold">{{ __('Earnings by payment') }}</h2>
                <x-bar-list :label="__('Earnings by payment')" :rows="array_map(fn ($p) => ['label' => $p['label'], 'value' => $p['amount'], 'display' => $peso($p['amount'])], $r['byPayment'])" />
                <table class="mt-4 w-full text-left text-sm">
                    <thead><tr class="border-b border-line text-slate-600"><th class="py-1.5 font-medium">{{ __('Paid by') }}</th><th class="py-1.5 text-right font-medium">{{ __('Jobs') }}</th><th class="py-1.5 text-right font-medium">{{ __('Amount') }}</th></tr></thead>
                    <tbody>
                        @foreach ($r['byPayment'] as $row)
                            <tr class="border-b border-line/60"><td class="py-1.5">{{ $row['label'] }}</td><td class="py-1.5 text-right tabular-nums">{{ $row['jobs'] }}</td><td class="py-1.5 text-right tabular-nums">{{ $peso($row['amount']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            <section class="card" aria-labelledby="towns-heading">
                <h2 id="towns-heading" class="mb-2 font-semibold">{{ __('By town') }}</h2>
                @if ($r['byTown'] === [])
                    <p class="text-slate-600">{{ __('No jobs done in this range.') }}</p>
                @else
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-line text-slate-600"><th class="py-1.5 font-medium">{{ __('Town') }}</th><th class="py-1.5 text-right font-medium">{{ __('Jobs') }}</th><th class="py-1.5 text-right font-medium">{{ __('Earnings') }}</th></tr></thead>
                        <tbody>
                            @foreach ($r['byTown'] as $row)
                                <tr class="border-b border-line/60"><td class="py-1.5">{{ $row['label'] }}</td><td class="py-1.5 text-right tabular-nums">{{ $row['jobs'] }}</td><td class="py-1.5 text-right tabular-nums">{{ $peso($row['earnings']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <section class="card" aria-labelledby="techs-heading">
                <h2 id="techs-heading" class="mb-2 font-semibold">{{ __('By technician') }}</h2>
                @if ($r['byTechnician'] === [])
                    <p class="text-slate-600">{{ __('No jobs done in this range.') }}</p>
                @else
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-line text-slate-600"><th class="py-1.5 font-medium">{{ __('Technician') }}</th><th class="py-1.5 text-right font-medium">{{ __('Jobs worked') }}</th></tr></thead>
                        <tbody>
                            @foreach ($r['byTechnician'] as $row)
                                <tr class="border-b border-line/60"><td class="py-1.5">{{ $row['label'] }}</td><td class="py-1.5 text-right tabular-nums">{{ $row['jobs'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        </div>
    </div>
@endsection
