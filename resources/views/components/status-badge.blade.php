@props(['status', 'pulse' => null])

@php($pulse ??= $status === \App\Enums\BookingStatus::InProgress)

<span {{ $attributes->class(['badge gap-1.5', $status->badgeClasses()]) }}>
    <span class="live-dot" @if ($pulse) data-pulse @endif aria-hidden="true"></span>
    {{ $status->label() }}
</span>
