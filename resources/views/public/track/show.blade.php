@extends('layouts.public')

@section('title', 'Booking '.$booking->reference_code)

@use('App\Enums\BookingStatus')

{{-- Layout adapted from the "Order Tracking" card by emiralbayrak038 on 21st.dev (rebuilt in Blade, no React). --}}
@section('content')
    @php
        $status = $booking->status;
        $step = $status->progressStep();
        $stopped = $step === null;
        $completed = $status === BookingStatus::Completed;
        $hasVisit = $booking->scheduled_date && ! $stopped;
        $visitDay = ($hasVisit ? $booking->scheduled_date : $booking->preferred_date)->format('D, M j');
        $visitTime = $hasVisit && $booking->scheduled_time ? $booking->timeLabel() : null;
        $technicians = $booking->technicians->map->firstName();
        $phone = config('cooltek.business.phone');
        $messenger = config('cooltek.business.messenger_url');

        $timeline = [
            1 => ['Request received', $booking->created_at->format('M j, g:i A')],
            2 => [
                $status === BookingStatus::Waitlisted ? 'Waiting for an open day' : 'Date and time confirmed',
                $hasVisit ? $visitDay.($visitTime ? ' · '.$visitTime : '') : 'The shop will call or message you',
            ],
            3 => ['Technician at work', $technicians->isNotEmpty() ? $technicians->join(', ') : 'On the day of your visit'],
            4 => ['Job done', 'Your 3-month warranty starts'],
        ];
        $barWidth = [1 => 'w-1/4', 2 => 'w-1/2', 3 => 'w-3/4', 4 => 'w-full'][$step] ?? 'w-0';
    @endphp

    <article class="card p-5">
        {{-- Header: code, copy, live status --}}
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-sm font-semibold text-slate-500">Booking code</p>
                <h1 class="font-mono text-2xl font-extrabold tracking-wide">{{ $booking->reference_code }}</h1>
                <button type="button" class="mt-1 inline-flex min-h-9 items-center gap-1.5 rounded-full bg-slate-100 px-3 text-sm font-bold text-slate-700 hover:bg-slate-200"
                        data-copy="{{ $booking->reference_code }}" hidden>
                    <x-icon name="copy" class="h-4 w-4" /> <span data-copy-label>Copy code</span>
                </button>
            </div>
            <x-status-badge :status="$status" :pulse="! $status->isFinal()" class="mt-1 px-3 py-1.5 text-sm" />
        </div>

        <p class="mt-2 text-slate-700">{{ $status->customerMessage() }}</p>

        {{-- What and when --}}
        <div class="mt-4 flex items-center gap-3 rounded-2xl bg-slate-50 p-3 ring-1 ring-slate-900/5">
            <span class="icon-chip bg-linear-to-br from-cool-100 to-brand-100 text-brand-700">
                <x-icon :name="$booking->serviceType->icon()" />
            </span>
            <span class="min-w-0 flex-1">
                <span class="block truncate font-bold">{{ $booking->serviceType->type_name }}</span>
                <span class="block text-sm text-slate-600">{{ $booking->units_count }} {{ Str::plural('unit', $booking->units_count) }} · {{ $booking->area->area_name }}</span>
            </span>
            <span class="text-right">
                <span class="block text-xs font-semibold text-slate-500">{{ $hasVisit ? 'Visit' : 'Preferred day' }}</span>
                <span @class(['block font-extrabold', 'text-emerald-700' => $completed, 'text-slate-900' => ! $completed])>{{ $visitDay }}</span>
                @if ($visitTime)
                    <span class="block text-sm font-semibold text-slate-700">{{ $visitTime }}</span>
                @endif
            </span>
        </div>

        @if ($stopped)
            <div class="mt-4 flex items-center gap-3 rounded-2xl bg-slate-100 p-3 text-slate-700">
                <x-icon name="ban" class="h-6 w-6 shrink-0" />
                <p class="font-semibold">This booking is closed. Need help? Call or message the shop below.</p>
            </div>
        @else
            {{-- Progress --}}
            <div class="progress mt-5" aria-hidden="true">
                <span @class([$barWidth, 'bg-linear-to-r from-cool-500 to-emerald-500'])></span>
            </div>

            <ol class="mt-4" aria-label="Progress">
                @foreach ($timeline as $number => [$title, $detail])
                    @php
                        $done = $number < $step || $completed;
                        $current = $number === $step && ! $completed;
                    @endphp
                    <li class="relative flex gap-3 pb-5 last:pb-0" @if ($current) aria-current="step" @endif>
                        @unless ($loop->last)
                            <span aria-hidden="true" @class(['absolute top-9 bottom-1 left-[15px] w-0.5 rounded-full', 'bg-emerald-400' => $done, 'bg-slate-200' => ! $done])></span>
                        @endunless

                        <span class="relative flex h-8 w-8 shrink-0 items-center justify-center" aria-hidden="true">
                            @if ($done)
                                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-emerald-500 text-white shadow-sm">
                                    <x-icon name="check" class="h-4.5 w-4.5" />
                                </span>
                            @elseif ($current)
                                <span class="absolute inset-0 animate-ping rounded-full bg-cool-500/30"></span>
                                <span class="relative flex h-8 w-8 items-center justify-center rounded-full bg-white ring-[3px] ring-cool-500">
                                    <span class="h-2.5 w-2.5 rounded-full bg-cool-500"></span>
                                </span>
                            @else
                                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-white text-sm font-bold text-slate-400 ring-2 ring-slate-200">{{ $number }}</span>
                            @endif
                        </span>

                        <span class="min-w-0 flex-1 pt-0.5">
                            <span @class(['block font-bold', 'text-slate-900' => $done || $current, 'text-slate-500' => ! $done && ! $current])>{{ $title }}</span>
                            <span @class(['block text-sm', 'text-slate-600' => $done || $current, 'text-slate-500' => ! $done && ! $current])>{{ $done || $current ? $detail : 'Not yet' }}</span>
                        </span>
                        <span class="sr-only">{{ $done ? '(done)' : ($current ? '(now)' : '(not yet)') }}</span>
                    </li>
                @endforeach
            </ol>
        @endif

        {{-- Who to contact --}}
        <div class="mt-5 flex items-center gap-3 border-t border-slate-100 pt-4">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-linear-to-br from-brand-600 to-brand-800 text-lg font-extrabold text-white" aria-hidden="true">
                @if ($technicians->isNotEmpty() && ! $status->isFinal())
                    {{ mb_substr($technicians->first(), 0, 1) }}
                @else
                    <x-icon name="aircon" class="h-6 w-6" />
                @endif
            </span>
            <span class="min-w-0 flex-1">
                @if ($technicians->isNotEmpty() && ! $status->isFinal())
                    <span class="block truncate font-bold">{{ $technicians->join(', ') }}</span>
                    <span class="block text-sm text-slate-600">Your {{ Str::plural('technician', $technicians->count()) }}</span>
                @else
                    <span class="block truncate font-bold">{{ config('cooltek.business.short_name') }}</span>
                    <span class="block text-sm text-slate-600">Questions? Contact the shop</span>
                @endif
            </span>
            @if ($messenger)
                <a href="{{ $messenger }}" target="_blank" rel="noopener" class="flex h-12 w-12 items-center justify-center rounded-2xl bg-white text-brand-700 ring-2 ring-slate-200 ring-inset hover:bg-slate-50">
                    <x-icon name="message" /><span class="sr-only">Message the shop on Messenger</span>
                </a>
            @endif
            @if ($phone)
                <a href="tel:{{ preg_replace('/\D/', '', $phone) }}" class="flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-700 text-white shadow-sm hover:bg-brand-800">
                    <x-icon name="phone" /><span class="sr-only">Call the shop</span>
                </a>
            @endif
        </div>
    </article>

    @if ($status->customerCanCancel())
        <details class="card group mt-4">
            <summary class="flex cursor-pointer list-none items-center justify-between font-bold text-rose-800">
                Cancel this booking
                <x-icon name="chevron-right" class="transition group-open:rotate-90" />
            </summary>
            <form method="POST" action="{{ route('track.cancel') }}" class="mt-4 space-y-4"
                  data-confirm="Cancel booking {{ $booking->reference_code }}?">
                @csrf
                <div>
                    <label for="reason" class="label">Why? <span class="font-normal text-slate-600">(optional)</span></label>
                    <select id="reason" name="reason" class="input">
                        <option value="">Prefer not to say</option>
                        <option value="schedule_changed">My schedule changed</option>
                        <option value="not_needed">I don't need it anymore</option>
                        <option value="found_other">I found another option</option>
                        <option value="other">Other reason</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-danger w-full">Yes, cancel (free)</button>
            </form>
        </details>
    @endif

    <form method="POST" action="{{ route('track.forget') }}" class="mt-4">
        @csrf
        <button type="submit" class="btn btn-secondary w-full"><x-icon name="logout" /> Done, remove from this phone</button>
    </form>
@endsection
