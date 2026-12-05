@props(['info', 'service' => null])

{{-- Busy level bar for one service on one day. The width uses fixed classes (no inline styles, so the CSP stays strict). --}}
@php
    $level = $info['level'];
    $guide = $info['guide'];
    $load = $info['load'];
    $ratio = $guide ? min(1, $load / $guide) : ($level === \App\Enums\DayLevel::Open ? 0 : 1);
    if (in_array($level, [\App\Enums\DayLevel::Full, \App\Enums\DayLevel::Closed], true)) {
        $ratio = 1;
    }
    $widths = ['w-0', 'w-1/12', 'w-2/12', 'w-3/12', 'w-4/12', 'w-5/12', 'w-6/12', 'w-7/12', 'w-8/12', 'w-9/12', 'w-10/12', 'w-11/12', 'w-full'];
    $width = $widths[(int) round($ratio * 12)];
@endphp

<div {{ $attributes }}>
    <div class="flex items-baseline justify-between gap-2 text-sm">
        <span class="font-semibold text-slate-900">{{ $service?->type_name }}</span>
        <span class="font-semibold {{ match ($level) { \App\Enums\DayLevel::Open => 'text-emerald-800', \App\Enums\DayLevel::Busy => 'text-amber-800', \App\Enums\DayLevel::Full => 'text-rose-800', default => 'text-slate-700' } }}">
            {{ $level->label() }}
            @if ($guide)
                <span class="font-normal text-slate-700">({{ $load }} of about {{ $guide }})</span>
            @endif
        </span>
    </div>
    <div class="mt-1 h-3 w-full overflow-hidden rounded-full bg-slate-200" aria-hidden="true">
        <div class="h-3 rounded-full {{ $level->barClasses() }} {{ $width }}"></div>
    </div>
    @if ($info['overridden'])
        <p class="mt-1 text-xs text-slate-600">Set by the administrator{{ $info['note'] ? ': '.$info['note'] : '' }}</p>
    @endif
</div>
