{{--
    One job on an agenda.
    Expects: $job (Booking with customer, serviceType, area; technicians when $showTeam), $href.
    Optional: $showTeam (default true), $showDate (default false).
--}}
@php
    $showTeam ??= true;
    $showDate ??= false;
    [$clock, $meridiem] = $job->scheduled_time ? explode(' ', $job->timeLabel()) : ['—', ''];
@endphp
<a href="{{ $href }}" class="card-link flex items-stretch gap-3">
    <span class="flex w-18 shrink-0 flex-col items-center justify-center rounded-2xl bg-linear-to-b from-brand-50 to-cool-50 py-2 text-brand-800 ring-1 ring-brand-100">
        @if ($showDate && $job->scheduled_date)
            <span class="text-xs font-bold uppercase">{{ $job->scheduled_date->format('M j') }}</span>
        @endif
        <span class="text-lg leading-none font-extrabold">{{ $clock }}</span>
        <span class="text-xs font-bold">{{ $meridiem ?: 'No time' }}</span>
    </span>
    <span class="min-w-0 flex-1">
        <span class="flex items-start justify-between gap-2">
            <span class="truncate text-lg font-bold">{{ $job->customer->full_name }}</span>
            <x-status-badge :status="$job->status" />
        </span>
        <span class="mt-0.5 flex items-center gap-1.5 text-slate-700">
            <x-icon :name="$job->serviceType->icon()" class="h-5 w-5 text-cool-600" />
            {{ $job->serviceType->type_name }} · {{ $job->units_count }} {{ Str::plural('unit', $job->units_count) }}
        </span>
        <span class="flex items-center gap-1.5 text-slate-700">
            <x-icon name="map-pin" class="h-5 w-5 text-cool-600" /> {{ $job->area->area_name }}
        </span>
        @if ($showTeam)
            @if ($job->technicians->isNotEmpty())
                <span class="flex items-center gap-1.5 text-slate-700">
                    <x-icon name="user" class="h-5 w-5 text-cool-600" /> {{ $job->technicians->pluck('full_name')->join(', ') }}
                </span>
            @elseif (! $job->status->isFinal())
                <span class="badge mt-1 bg-rose-100 text-rose-900"><x-icon name="alert" class="h-4 w-4" /> Needs a technician</span>
            @endif
        @endif
    </span>
    <x-icon name="chevron-right" class="self-center text-slate-400" />
</a>
