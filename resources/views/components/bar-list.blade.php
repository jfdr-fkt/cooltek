@props(['rows', 'label'])

{{--
    Horizontal bars, one series (so no legend: the heading names it). Each row: its name above,
    the bar (16px, rounded at the data end, square at the baseline) and its value at the tip.
    Hovering a bar shows its value; the same values are in the table below the chart.
    $rows: list of ['label' => string, 'value' => number, 'display' => string]
--}}
@php
    $max = max(array_column($rows, 'value') ?: [0]);
    // Bars use 80% of the width at most, leaving room for the value after the longest one.
    $width = fn (float $value): float => $max > 0 ? round($value / $max * 80, 2) : 0;
@endphp

<ul {{ $attributes->class(['space-y-3']) }} role="list" aria-label="{{ $label }}">
    @foreach ($rows as $row)
        @php($w = $width((float) $row['value']))
        <li>
            <span class="block text-sm text-slate-700">{{ $row['label'] }}</span>
            <svg class="chart-row" aria-hidden="true" focusable="false">
                @if ($w > 0)
                    <g class="chart-mark">
                        <title>{{ $row['label'] }}: {{ $row['display'] }}</title>
                        <rect class="chart-bar" x="0" y="2" width="{{ $w }}%" height="16" rx="4" />
                        @if ($w >= 2)
                            <rect class="chart-bar" x="0" y="2" width="4" height="16" />
                        @endif
                    </g>
                @endif
                <text class="chart-value" x="{{ $w }}%" dx="{{ $w > 0 ? 8 : 0 }}" y="14.5">{{ $row['display'] }}</text>
            </svg>
            <span class="sr-only">{{ $row['display'] }}</span>
        </li>
    @endforeach
</ul>
