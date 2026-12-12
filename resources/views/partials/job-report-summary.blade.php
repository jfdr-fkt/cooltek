{{-- Expects $booking with report, unit and warranties loaded. --}}
@php($report = $booking->report)
<dl class="grid grid-cols-3 gap-y-2 text-sm">
    <dt class="text-slate-600">{{ __('Unit') }}</dt>
    <dd class="col-span-2">{{ $booking->unit?->label() ?? '—' }}</dd>
    <dt class="text-slate-600">{{ __('Findings') }}</dt>
    <dd class="col-span-2 whitespace-pre-line">{{ $report->findings ?: '—' }}</dd>
    <dt class="text-slate-600">{{ __('Work done') }}</dt>
    <dd class="col-span-2 whitespace-pre-line">{{ $report->work_done ?: '—' }}</dd>
    <dt class="text-slate-600">{{ __('Assessed price') }}</dt>
    <dd class="col-span-2">{{ $report->assessed_price !== null ? '₱'.number_format((float) $report->assessed_price, 2) : '—' }}</dd>
    <dt class="text-slate-600">{{ __('Paid') }}</dt>
    <dd class="col-span-2">
        {{ $report->amount_paid !== null ? '₱'.number_format((float) $report->amount_paid, 2) : '—' }}
        {{ $report->payment_method ? '· '.$report->payment_method->label() : '' }}
        @if ($report->payment_reference)
            {{ __('· Ref. ending :digits', ['digits' => substr($report->payment_reference, -4)]) }}
        @endif
    </dd>
    <dt class="text-slate-600">{{ __('Finished') }}</dt>
    <dd class="col-span-2">{{ $report->finished_at?->translatedFormat('M j, Y g:i A') ?? '—' }}</dd>
</dl>

@if ($booking->warranties->isNotEmpty())
    <h3 class="mt-4 text-sm font-semibold">{{ __('Warranty') }}</h3>
    <ul class="mt-1 space-y-1 text-sm">
        @foreach ($booking->warranties as $warranty)
            @php($current = $warranty->currentStatus())
            <li class="flex flex-wrap items-center gap-2">
                <span class="badge {{ $current->badgeClasses() }}">{{ $current->label() }}</span>
                {{ $warranty->warranty_type->label() }}: {{ __(':from to :to', ['from' => $warranty->start_date->translatedFormat('M j, Y'), 'to' => $warranty->end_date->translatedFormat('M j, Y')]) }}
            </li>
        @endforeach
    </ul>
@endif
