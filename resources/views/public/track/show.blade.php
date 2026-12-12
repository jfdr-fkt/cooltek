@extends('layouts.public')

@section('title', 'Booking '.$booking->reference_code)

@use('App\Enums\BookingStatus')
@use('App\Models\Booking')

{{-- Layout adapted from the "Order Tracking" card by emiralbayrak038 on 21st.dev (rebuilt in Blade, no React). --}}
@section('content')
    @php
        $status = $booking->status;
        $step = $status->progressStep();
        $stopped = $step === null;
        $completed = $status === BookingStatus::Completed;
        $hasVisit = $booking->scheduled_date && ! $stopped;
        $visitDay = ($hasVisit ? $booking->scheduled_date : $booking->preferred_date)->translatedFormat('D, M j');
        $visitTime = $hasVisit && $booking->scheduled_time ? $booking->timeLabel() : null;
        $technicians = $booking->technicians->map->firstName();
        $phone = config('cooltek.business.phone');
        $messenger = config('cooltek.business.messenger_url');

        $timeline = [
            1 => [__('Request received'), $booking->created_at->translatedFormat('M j, g:i A')],
            2 => [
                $status === BookingStatus::Waitlisted ? __('Waiting for an open day') : __('Date and time confirmed'),
                $hasVisit ? $visitDay.($visitTime ? ' · '.$visitTime : '') : __('The shop will call or message you'),
            ],
            3 => [__('Technician at work'), $technicians->isNotEmpty() ? $technicians->join(', ') : __('On the day of your visit')],
            4 => [__('Job done'), __('Your 3-month warranty starts')],
        ];
        $barWidth = [1 => 'w-1/4', 2 => 'w-1/2', 3 => 'w-3/4', 4 => 'w-full'][$step] ?? 'w-0';
    @endphp

    <article class="card p-5">
        {{-- Header: code, copy, live status --}}
        <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
            <div>
                <p class="text-sm text-slate-600">{{ __('Booking code') }}</p>
                <h1 class="font-mono text-2xl font-semibold tracking-wide">{{ $booking->reference_code }}</h1>
            </div>
            <x-status-badge :status="$status" :pulse="! $status->isFinal()" class="mt-1 px-3 py-1" />
        </div>
        <button type="button" class="js-only mt-2 inline-flex min-h-9 items-center gap-1.5 rounded-full bg-slate-100 px-3 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-200"
                data-copy="{{ $booking->reference_code }}">
            <x-icon name="copy" class="h-4 w-4" /> <span data-copy-label>{{ __('Copy code') }}</span>
        </button>

        <p class="mt-3 text-slate-700">{{ $status->customerMessage() }}</p>

        {{-- What and when --}}
        <dl class="mt-4 grid grid-cols-2 gap-4 border-y border-line py-4">
            <div>
                <dt class="text-sm text-slate-600">{{ trans_choice('Service|Services', $booking->services->count()) }}</dt>
                @foreach ($booking->services as $service)
                    <dd class="font-semibold">{{ __($service->type_name) }} <span class="text-sm font-normal text-slate-600">· {{ Booking::unitsText($service->pivot->units_count) }}</span></dd>
                @endforeach
                <dd class="text-sm text-slate-600">{{ $booking->area->area_name }}</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-600">{{ $hasVisit ? __('Visit') : __('Preferred day') }}</dt>
                <dd @class(['font-semibold', 'text-emerald-700' => $completed])>{{ $visitDay }}</dd>
                @if ($visitTime)
                    <dd class="text-sm text-slate-600">{{ $visitTime }}</dd>
                @endif
            </div>
        </dl>

        @if ($stopped)
            <div class="mt-4 flex items-start gap-3 rounded-xl bg-slate-100 p-3 text-slate-700">
                <x-icon name="ban" class="h-6 w-6 shrink-0" />
                <p>{{ __('This booking is closed. Need help? Call or message the shop below.') }}</p>
            </div>
        @else
            {{-- Progress --}}
            <div class="progress mt-5" aria-hidden="true">
                <span @class([$barWidth, 'bg-linear-to-r from-cool-500 to-emerald-500'])></span>
            </div>

            <ol class="stagger mt-5" aria-label="{{ __('Progress') }}">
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
                                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-emerald-600 text-white">
                                    <x-icon name="check" class="h-4.5 w-4.5" />
                                </span>
                            @elseif ($current)
                                <span class="absolute inset-0 animate-ping rounded-full bg-cool-500/25"></span>
                                <span class="relative flex h-8 w-8 items-center justify-center rounded-full bg-white ring-[3px] ring-cool-500 ring-inset">
                                    <span class="h-2.5 w-2.5 rounded-full bg-cool-500"></span>
                                </span>
                            @else
                                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-white text-sm font-medium text-slate-500 ring-2 ring-slate-200 ring-inset">{{ $number }}</span>
                            @endif
                        </span>

                        <span class="min-w-0 flex-1 pt-0.5">
                            <span @class(['block', 'font-semibold text-ink' => $current, 'font-medium text-ink' => $done, 'text-slate-500' => ! $done && ! $current])>{{ $title }}</span>
                            <span @class(['block text-sm', 'text-slate-600' => $done || $current, 'text-slate-500' => ! $done && ! $current])>{{ $done || $current ? $detail : __('Not yet') }}</span>
                        </span>
                        <span class="sr-only">{{ $done ? '(done)' : ($current ? '(now)' : __('(not yet)')) }}</span>
                    </li>
                @endforeach
            </ol>
        @endif

        {{-- Who to contact --}}
        <div class="mt-5 flex items-center gap-3 border-t border-line pt-4">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-brand-50 text-lg font-semibold text-brand-700" aria-hidden="true">
                @if ($technicians->isNotEmpty() && ! $status->isFinal())
                    {{ mb_substr($technicians->first(), 0, 1) }}
                @else
                    <x-icon name="aircon" class="h-6 w-6" />
                @endif
            </span>
            <span class="min-w-0 flex-1">
                @if ($technicians->isNotEmpty() && ! $status->isFinal())
                    <span class="block font-semibold">{{ $technicians->join(', ') }}</span>
                    <span class="block text-sm text-slate-600">{{ trans_choice('Your technician|Your technicians', $technicians->count()) }}</span>
                @else
                    <span class="block font-semibold">{{ config('cooltek.business.short_name') }}</span>
                    <span class="block text-sm text-slate-600">{{ __('Questions? Contact the shop') }}</span>
                @endif
            </span>
            @if ($messenger)
                <a href="{{ $messenger }}" target="_blank" rel="noopener" class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-white text-brand-700 ring-1 ring-slate-300 ring-inset transition-colors hover:bg-slate-50">
                    <x-icon name="message" /><span class="sr-only">{{ __('Message the shop on Messenger') }}</span>
                </a>
            @endif
            @if ($phone)
                <a href="tel:{{ preg_replace('/\D/', '', $phone) }}" class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-brand-700 text-white transition-colors hover:bg-brand-800">
                    <x-icon name="phone" /><span class="sr-only">{{ __('Call the shop') }}</span>
                </a>
            @endif
        </div>
    </article>

    {{-- After the job: the aircon's code (the same one as its QR sticker, if the technician put one on). --}}
    @if ($unitQr)
        <section class="card mt-4 p-5 text-center" aria-labelledby="again-heading">
            <h2 id="again-heading" class="text-lg font-semibold">{{ __('Book this aircon again in two taps') }}</h2>
            <p class="mt-1 text-slate-600">{{ __('Screenshot this code, or open the aircon\'s page and save it. Scanning the code opens the same page.') }}</p>
            <div class="mx-auto mt-4 w-48 max-w-full overflow-hidden rounded-xl ring-1 ring-line">{!! $unitQr !!}</div>
            <a href="{{ $unitUrl }}" class="btn btn-secondary mt-4 w-full"><x-icon name="aircon" /> {{ __('Open your aircon\'s page') }}</a>
        </section>
    @endif

    @if ($status->customerCanCancel())
        <details class="card group mt-4">
            <summary class="flex min-h-8 cursor-pointer list-none items-center justify-between font-medium text-rose-800">
                {{ __('Cancel this booking') }}
                <x-icon name="chevron-right" class="shrink-0 transition-transform duration-300 ease-soft group-open:rotate-90" />
            </summary>
            <form method="POST" action="{{ route('track.cancel') }}" class="mt-4 space-y-4"
                  data-hold="{{ __('Cancel booking :code?', ['code' => $booking->reference_code]) }}">
                @csrf
                <div>
                    <label for="reason" class="label">{{ __('Why?') }} <span class="font-normal text-slate-600">{{ __('(optional)') }}</span></label>
                    <x-select id="reason" name="reason" class="input">
                        <option value="">{{ __('Prefer not to say') }}</option>
                        <option value="schedule_changed">{{ __('My schedule changed') }}</option>
                        <option value="not_needed">{{ __('I don\'t need it anymore') }}</option>
                        <option value="found_other">{{ __('I found another option') }}</option>
                        <option value="other">{{ __('Other reason') }}</option>
                    </x-select>
                </div>
                <button type="submit" class="btn btn-danger w-full">{{ __('Yes, cancel (free)') }}</button>
            </form>
        </details>
    @endif

    <form method="POST" action="{{ route('track.forget') }}" class="mt-4">
        @csrf
        <button type="submit" class="btn btn-secondary w-full"><x-icon name="logout" /> {{ __('Done, remove from this phone') }}</button>
    </form>
@endsection
