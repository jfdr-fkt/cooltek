@props(['points', 'label', 'summary'])

{{--
    Columns over time, one series. A fixed 160px plot; each column is its own small SVG drawn in
    percentages (so its 4px rounded top stays round at any width), at most 24px wide, 2px apart.
    Hairline grid at 0, half and the top with whole-number labels; the busiest column is labelled,
    the rest show on hover. Screen readers get the summary; everyone gets the table under the chart.
    $points: list of ['label' => string, 'short' => string, 'value' => int]
--}}
@php
    $values = array_column($points, 'value');
    $peak = max($values ?: [0]);
    // Whole-number scale with a clean top (at least 2, even, so the middle line is whole too).
    $top = max(2, $peak + ($peak % 2));
    $busiest = $peak > 0 ? array_search($peak, $values, true) : null;
    $count = count($points);
    $ticks = $count > 1 ? array_values(array_unique([0, intdiv($count - 1, 2), $count - 1])) : [0];
@endphp

<figure {{ $attributes->class(['pt-5']) }}>
    <div class="flex gap-2" role="img" aria-label="{{ $label }}. {{ $summary }}">
        {{-- y axis --}}
        <div class="relative h-40 w-6 shrink-0 text-right text-xs text-slate-500" aria-hidden="true">
            <span class="absolute -top-2 right-0">{{ $top }}</span>
            <span class="absolute top-[calc(50%-0.5rem)] right-0">{{ $top / 2 }}</span>
            <span class="absolute right-0 -bottom-2">0</span>
        </div>
        {{-- plot --}}
        <div class="relative h-40 min-w-0 flex-1" aria-hidden="true">
            <span class="chart-grid top-0"></span>
            <span class="chart-grid top-1/2"></span>
            <span class="chart-grid bottom-0"></span>
            <div class="relative grid h-full grid-flow-col gap-0.5 [grid-auto-columns:minmax(0,1fr)]">
                @foreach ($points as $index => $point)
                    @php($pct = $top > 0 ? round($point['value'] / $top * 100, 2) : 0)
                    <div class="chart-mark relative mx-auto h-full w-full max-w-6">
                        <svg class="h-full w-full overflow-visible" focusable="false">
                            <title>{{ $point['label'] }}: {{ $point['value'] }} {{ Str::plural('job', $point['value']) }}</title>
                            {{-- invisible full-height hit area, so thin or empty columns are easy to hover --}}
                            <rect x="0" y="0" width="100%" height="100%" fill="transparent" />
                            @if ($pct > 0)
                                <rect class="chart-bar" x="0" y="{{ 100 - $pct }}%" width="100%" height="{{ $pct }}%" rx="4" />
                                @if ($pct >= 3)
                                    <rect class="chart-bar" x="0" y="100%" width="100%" height="4" transform="translate(0 -4)" />
                                @endif
                            @endif
                            @if ($index === $busiest)
                                <text class="chart-value" x="50%" y="{{ 100 - $pct }}%" dy="-6" text-anchor="middle">{{ $point['value'] }}</text>
                            @endif
                        </svg>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    {{-- x axis: first, middle and last only --}}
    <div class="mt-2 ml-8 flex justify-between text-xs text-slate-500" aria-hidden="true">
        @foreach ($ticks as $tick)
            <span>{{ $points[$tick]['short'] }}</span>
        @endforeach
    </div>
</figure>
