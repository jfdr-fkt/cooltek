{{--
    One job on an agenda.
    Expects: $job (Booking with customer, services, area; technicians when $showTeam), $href.
    Optional: $showTeam (default true), $showDate (default false), $alarm (AlarmService::stateFor()).
--}}
@php
    $showTeam ??= true;
    $showDate ??= false;
    $alarm ??= null;
    [$clock, $meridiem] = $job->scheduled_time ? explode(' ', $job->timeLabel()) : ['—', ''];
@endphp
<a href="{{ $href }}" class="card-link flex items-start gap-3">
    <span class="flex w-16 shrink-0 flex-col items-center rounded-xl bg-slate-50 py-2 ring-1 ring-line">
        @if ($showDate && $job->scheduled_date)
            <span class="text-xs font-medium text-slate-600">{{ $job->scheduled_date->translatedFormat('M j') }}</span>
        @endif
        <span class="text-lg leading-snug font-semibold">{{ $clock }}</span>
        <span class="text-xs text-slate-600">{{ $meridiem ?: __('No time') }}</span>
    </span>
    <span class="min-w-0 flex-1">
        <span class="block text-[1.0625rem] leading-snug font-semibold">{{ $job->customer->full_name }}</span>
        <span class="mt-0.5 block text-slate-600">
            {{ $job->servicesLabel() }} · {{ $job->area->area_name }}
        </span>
        @if ($showTeam && $job->technicians->isNotEmpty())
            <span class="block text-slate-600">{{ $job->technicians->pluck('full_name')->join(', ') }}</span>
        @endif
        <span class="mt-2 flex flex-wrap items-center gap-1.5">
            <x-status-badge :status="$job->status" />
            @if ($showTeam && $job->technicians->isEmpty() && ! $job->status->isFinal())
                <span class="badge bg-rose-50 text-rose-800 ring-1 ring-rose-200"><x-icon name="alert" class="h-4 w-4" /> {{ __('Needs a technician') }}</span>
            @endif
            @if ($alarm)
                <span @class([
                    'badge',
                    'bg-amber-100 text-amber-900 ring-1 ring-amber-300' => $alarm['tone'] === 'ringing',
                    'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200' => $alarm['tone'] === 'answered',
                ])><x-icon name="bell" class="h-4 w-4" /> {{ $alarm['label'] }}</span>
            @endif
        </span>
    </span>
    <x-icon name="chevron-right" class="mt-2 shrink-0 text-slate-400" />
</a>
