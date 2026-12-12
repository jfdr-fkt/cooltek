@extends('layouts.public')

@section('title', __('Request received'))

@use('App\Models\Booking')

@php
    $place = collect([$booking->barangay?->barangay_name, $booking->area->area_name])->filter()->join(', ');
    // What the saved picture shows (app.js, initSavePictures): only what this page shows, never the
    // customer's name, number or address.
    $picture = [
        'title' => __('Booking request'),
        'shop' => config('cooltek.business.name'),
        'code' => $booking->reference_code,
        'message' => $booking->status->customerMessage(),
        'rows' => [
            [trans_choice('Service|Services', $booking->services->count()), $booking->services->map(fn ($service): string => __($service->type_name).' · '.Booking::unitsText($service->pivot->units_count))->all()],
            [__('Preferred day'), [$booking->preferred_date->translatedFormat('l, F j, Y')]],
            [__('Place'), [$place]],
        ],
        'track' => __('Track it at :address with this code and your mobile number.', ['address' => preg_replace('#^https?://#', '', route('track.create'))]),
        'phone' => config('cooltek.business.phone') ? __('Questions? Call :phone.', ['phone' => config('cooltek.business.phone')]) : null,
        'file' => 'cooltek-booking-'.$booking->reference_code.'.png',
    ];
@endphp

@section('content')
    <div class="text-center">
        <div class="success-check" aria-hidden="true">
            {{-- pathLength="1" lets the CSS draw the tick from start to end whatever its real length. --}}
            <svg class="h-9 w-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                <path d="M5 12.5l4.5 4.5L19 7.5" pathLength="1" />
            </svg>
        </div>
        <h1 class="rise mt-4 text-[1.75rem] leading-tight font-semibold [animation-delay:50ms]">{{ __('Request sent') }}</h1>
        <p class="rise mt-1 text-slate-600 [animation-delay:100ms]">{{ $booking->status->customerMessage() }}</p>
    </div>

    <div class="rise mt-6 rounded-2xl bg-slate-50 p-5 text-center ring-1 ring-line [animation-delay:150ms]">
        <p class="text-slate-600">{{ __('Your booking code') }}</p>
        <p class="mt-1 font-mono text-[2rem] font-semibold tracking-widest text-brand-800">{{ $booking->reference_code }}</p>
        <div class="js-only mt-3 flex flex-wrap justify-center gap-2">
            <button type="button" class="btn btn-sm btn-soft" data-copy="{{ $booking->reference_code }}">
                <x-icon name="copy" class="h-5 w-5" /> <span data-copy-label>{{ __('Copy code') }}</span>
            </button>
            <button type="button" class="btn btn-sm btn-soft" data-save-picture="booking-picture">
                <x-icon name="download" class="h-5 w-5" /> <span data-save-label>{{ __('Save as picture') }}</span>
            </button>
        </div>
        <p class="mt-3 text-sm font-medium text-amber-900">{{ __('Keep this code. You need it to track your booking.') }}</p>
    </div>

    <dl class="rise mt-6 divide-y divide-line border-y border-line [animation-delay:200ms]">
        <div class="flex justify-between gap-4 py-3">
            <dt class="text-slate-600">{{ trans_choice('Service|Services', $booking->services->count()) }}</dt>
            <dd class="text-right font-medium">
                @foreach ($booking->services as $service)
                    <span class="block">{{ __($service->type_name) }} · {{ Booking::unitsText($service->pivot->units_count) }}</span>
                @endforeach
            </dd>
        </div>
        <div class="flex justify-between gap-4 py-3">
            <dt class="text-slate-600">{{ __('Preferred day') }}</dt>
            <dd class="text-right font-medium">{{ $booking->preferred_date->translatedFormat('l, F j') }}</dd>
        </div>
        <div class="flex justify-between gap-4 py-3">
            <dt class="text-slate-600">{{ __('Place') }}</dt>
            <dd class="text-right font-medium">{{ $place }}</dd>
        </div>
    </dl>

    <div class="mt-6 grid gap-2.5">
        <a href="{{ route('track.show') }}" class="btn btn-primary btn-lg">{{ __('See my booking') }}</a>
        <a href="{{ route('booking.create') }}" class="btn btn-secondary">{{ __('Book another') }}</a>
    </div>

    <script type="application/json" id="booking-picture">@json($picture)</script>
@endsection
