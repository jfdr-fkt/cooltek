@extends('layouts.staff')

@section('title', $booking->customer->full_name.' · '.$booking->services->pluck('type_name')->join(' + '))

@use('App\Enums\BookingStatus')
@use('App\Enums\PaymentMethod')
@use('App\Models\Booking')
@use('App\Support\PhoneNumber')

@php
    $status = $booking->status;
    $report = $booking->report;
    // Installation only: the unit recorded is the one put in today. A visit that also cleans or repairs
    // asks, as for any other unit.
    $isInstall = $booking->isInstallationOnly();
    $phone = $booking->customer->contact_number;
    $canStart = $canWork && in_array($status, [BookingStatus::Scheduled, BookingStatus::Confirmed, BookingStatus::Delayed], true);
    $canReport = $canWork && $status === BookingStatus::InProgress;
@endphp

@section('content')
    <x-back :href="route('tech.jobs.index')" :label="__('My jobs')" />

    {{-- Where and when --}}
    <section class="card" aria-labelledby="job-heading">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
            <p class="text-lg font-medium text-brand-800">{{ $booking->scheduled_date?->translatedFormat('D, M j') }} · {{ $booking->timeLabel() }}</p>
            <x-status-badge :status="$status" />
        </div>
        <h1 id="job-heading" class="mt-1 text-2xl leading-tight font-semibold">{{ $booking->customer->full_name }}</h1>

        <ul class="mt-4 space-y-3">
            @foreach ($booking->services as $service)
                <li class="flex items-center gap-3">
                    <span class="list-icon"><x-icon :name="$service->icon()" /></span>
                    <span>{{ $service->type_name }} · {{ Booking::unitsText($service->pivot->units_count) }}</span>
                </li>
            @endforeach
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon name="map-pin" /></span>
                <span class="min-w-0">
                    <span class="block">{{ $booking->service_address }}</span>
                    <span class="block text-sm text-slate-600">{{ collect([$booking->barangay?->barangay_name, $booking->area->locality ?? $booking->area->area_name])->filter()->join(', ') }}</span>
                    @if ($booking->pin())
                        <span class="block text-sm font-medium text-emerald-800">{{ __('Pinned on the map: Directions lead to the exact place.') }}</span>
                    @endif
                </span>
            </li>
            @if ($booking->technicians->count() > 1)
                <li class="flex items-center gap-3">
                    <span class="list-icon"><x-icon name="users" /></span>
                    <span>{{ $booking->technicians->pluck('full_name')->join(', ') }}</span>
                </li>
            @endif
        </ul>

        @unless ($status->isFinal())
            <div class="mt-4 grid grid-cols-2 gap-2">
                @if ($phone)
                    <a href="tel:{{ $phone }}" class="btn btn-primary"><x-icon name="phone" /> {{ __('Call') }}<span class="sr-only"> {{ PhoneNumber::format($phone) }}</span></a>
                @endif
                <a href="{{ $booking->directionsUrl() }}" @class(['btn btn-secondary', 'col-span-2' => ! $phone]) target="_blank" rel="noopener noreferrer">
                    <x-icon name="map-pin" /> {{ __('Directions') }}<span class="sr-only"> {{ __('(opens Google Maps in a new tab)') }}</span>
                </a>
            </div>
        @endunless

        @if ($booking->problem_description)
            <div class="mt-4 rounded-xl bg-amber-50 p-3 ring-1 ring-amber-200">
                <p class="text-sm font-semibold text-amber-900">{{ __('Customer says') }}</p>
                <p class="whitespace-pre-line">{{ $booking->problem_description }}</p>
            </div>
        @endif

        @if ($booking->customer->units->isNotEmpty())
            <div class="mt-4">
                <p class="text-sm font-semibold text-slate-600">{{ __('Units on record') }}</p>
                <ul class="mt-1 space-y-1">
                    @foreach ($booking->customer->units as $unit)
                        <li class="flex flex-wrap items-center gap-x-2">
                            <x-icon name="aircon" class="h-5 w-5 text-cool-600" /> {{ $unit->label() }}
                            @if ($unit->unit_id === (int) $booking->unit_id && $status !== BookingStatus::Completed)
                                <span class="text-sm font-medium text-brand-700">{{ __('· booked from its QR sticker') }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>

    <x-error-summary class="mt-4" />

    @if ($canStart)
        <form method="POST" action="{{ route('tech.jobs.start', $booking) }}" class="mt-4">
            @csrf
            <button type="submit" class="btn btn-success btn-lg w-full"><x-icon name="play" /> {{ __('I\'m here, start job') }}</button>
        </form>
    @endif

    @if ($canReport)
        <form id="job-report-form" method="POST" action="{{ route('tech.jobs.report', $booking) }}" class="mt-4 space-y-4">
            @csrf

            {{-- 1. Unit --}}
            <fieldset class="card">
                <legend class="sr-only">{{ __('Which unit') }}</legend>
                <h2 class="mb-3 flex items-center gap-2 text-lg font-semibold" aria-hidden="true">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-brand-700 text-white">1</span> {{ __('Which unit?') }}
                </h2>
                <div class="space-y-2">
                    @foreach ($booking->customer->units as $unit)
                        <div>
                            <input type="radio" class="peer sr-only" id="unit-{{ $unit->unit_id }}" name="unit_id" value="{{ $unit->unit_id }}"
                                   @checked((string) old('unit_id', $booking->unit_id) === (string) $unit->unit_id)>
                            <label for="unit-{{ $unit->unit_id }}" class="choice justify-start"><x-icon name="aircon" class="h-5 w-5" /> {{ $unit->label() }}</label>
                        </div>
                    @endforeach
                    <div>
                        <input type="radio" class="peer sr-only" id="unit-new" name="unit_id" value=""
                               @checked(old('unit_id', $booking->unit_id) === null || old('unit_id') === '' || $booking->customer->units->isEmpty())>
                        <label for="unit-new" class="choice justify-start"><x-icon name="plus" class="h-5 w-5" /> {{ $isInstall ? __('New unit installed today') : __('A unit not on the list') }}</label>
                    </div>
                </div>
                <x-field-error name="unit_id" />

                <div id="new-unit-fields" class="mt-4 space-y-4 rounded-xl bg-slate-50 p-3">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="brand" class="label">{{ __('Brand') }}</label>
                            <input type="text" id="brand" name="brand" class="input" maxlength="50" placeholder="{{ __('Carrier') }}" value="{{ old('brand') }}">
                            <x-field-error name="brand" />
                        </div>
                        <div>
                            <label for="model" class="label">{{ __('Model / HP') }}</label>
                            <input type="text" id="model" name="model" class="input" maxlength="80" placeholder="{{ __('1.0 HP Inverter') }}" value="{{ old('model') }}">
                            <x-field-error name="model" />
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <input type="hidden" name="bought_at_citi" value="0">
                        <input type="checkbox" id="bought_at_citi" name="bought_at_citi" value="1" class="check mt-0" @checked(old('bought_at_citi'))>
                        <label for="bought_at_citi" class="font-medium">{{ __('Bought at Citi Hardware') }}</label>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="citi_receipt_no" class="label">{{ __('Receipt no.') }}</label>
                            <input type="text" id="citi_receipt_no" name="citi_receipt_no" class="input" maxlength="30" placeholder="{{ __('Optional') }}" value="{{ old('citi_receipt_no') }}">
                            <x-field-error name="citi_receipt_no" />
                        </div>
                        <div>
                            <label for="purchase_date" class="label">{{ __('Bought on') }}</label>
                            <input type="date" id="purchase_date" name="purchase_date" class="input" max="{{ now()->format('Y-m-d') }}" value="{{ old('purchase_date') }}">
                            <x-field-error name="purchase_date" />
                        </div>
                    </div>
                    @unless ($isInstall)
                        <div class="flex items-center gap-3">
                            <input type="hidden" name="installed_by_shop" value="0">
                            <input type="checkbox" id="installed_by_shop" name="installed_by_shop" value="1" class="check mt-0" @checked(old('installed_by_shop'))>
                            <label for="installed_by_shop" class="font-medium">{{ __('We installed it') }}</label>
                        </div>
                        <div>
                            <label for="install_date" class="label">{{ __('Installed on') }}</label>
                            <input type="date" id="install_date" name="install_date" class="input" max="{{ now()->format('Y-m-d') }}" value="{{ old('install_date') }}">
                            <x-field-error name="install_date" />
                        </div>
                    @endunless
                </div>

                <div class="mt-4">
                    <label for="sticker_code" class="label">{{ __('QR sticker code') }} <span class="font-normal text-slate-600">{{ __('(if you put one on)') }}</span></label>
                    <input type="text" id="sticker_code" name="sticker_code" class="input font-mono uppercase" maxlength="12" placeholder="{{ __('AC-4F9K2Q') }}"
                           autocomplete="off" autocapitalize="characters" spellcheck="false" value="{{ old('sticker_code') }}"
                           @error('sticker_code') aria-invalid="true" aria-describedby="sticker_code-error" @enderror>
                    <x-field-error name="sticker_code" />
                </div>
            </fieldset>

            {{-- 2. Work --}}
            <div class="card space-y-4">
                <h2 class="flex items-center gap-2 text-lg font-semibold">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-brand-700 text-white" aria-hidden="true">2</span> {{ __('What did you do?') }}
                </h2>
                <div>
                    <label for="findings" class="label">{{ __('What you found') }}</label>
                    <textarea id="findings" name="findings" class="input" rows="2" maxlength="2000" placeholder="{{ __('Clogged filter, dirty coil') }}">{{ old('findings', $report?->findings) }}</textarea>
                    <x-field-error name="findings" />
                </div>
                <div>
                    <label for="work_done" class="label">{{ __('Work done') }}</label>
                    <textarea id="work_done" name="work_done" class="input" rows="2" maxlength="2000" placeholder="{{ __('Chemical wash, drain flushed') }}">{{ old('work_done', $report?->work_done) }}</textarea>
                    <x-field-error name="work_done" />
                </div>
            </div>

            {{-- 3. Payment --}}
            <div class="card space-y-4">
                <h2 class="flex items-center gap-2 text-lg font-semibold">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-brand-700 text-white" aria-hidden="true">3</span> {{ __('Payment') }}
                </h2>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="assessed_price" class="label">{{ __('Price (₱)') }}</label>
                        <input type="number" id="assessed_price" name="assessed_price" class="input text-lg font-semibold" inputmode="decimal" min="0" max="500000" step="0.01"
                               value="{{ old('assessed_price', $report?->assessed_price) }}">
                        <x-field-error name="assessed_price" />
                    </div>
                    <div>
                        <label for="amount_paid" class="label">{{ __('Paid (₱)') }}</label>
                        <input type="number" id="amount_paid" name="amount_paid" class="input text-lg font-semibold" inputmode="decimal" min="0" max="500000" step="0.01"
                               value="{{ old('amount_paid', $report?->amount_paid) }}">
                        <x-field-error name="amount_paid" />
                    </div>
                </div>

                <fieldset>
                    <legend class="label">{{ __('Paid by') }}</legend>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach (PaymentMethod::cases() as $method)
                            <div>
                                <input type="radio" class="peer sr-only" id="pay-{{ $method->value }}" name="payment_method" value="{{ $method->value }}"
                                       @checked(old('payment_method', $report?->payment_method?->value) === $method->value)>
                                <label for="pay-{{ $method->value }}" class="choice"><x-icon :name="$method === PaymentMethod::Gcash ? 'phone' : 'cash'" class="h-5 w-5" /> {{ $method->label() }}</label>
                            </div>
                        @endforeach
                    </div>
                    <x-field-error name="payment_method" />
                </fieldset>

                <div id="gcash-field">
                    <label for="payment_reference" class="label">{{ __('GCash reference no.') }}</label>
                    <input type="text" id="payment_reference" name="payment_reference" class="input" inputmode="numeric" maxlength="40" autocomplete="off"
                           value="{{ old('payment_reference') }}">
                    <x-field-error name="payment_reference" />
                </div>
            </div>

            <div class="grid gap-2">
                <button type="submit" name="action" value="complete" class="btn btn-success btn-lg"
                        data-confirm="{{ __('Finish this job? The :months-month warranty starts today.', ['months' => config('cooltek.warranty.shop_months')]) }}">
                    <x-icon name="check" /> {{ __('Finish job') }}
                </button>
                <button type="submit" name="action" value="draft" class="btn btn-secondary" formnovalidate>{{ __('Save for later') }}</button>
            </div>
        </form>
    @endif

    @if ($canStart || $canReport)
        <details class="card group mt-4">
            <summary class="flex cursor-pointer list-none items-center justify-between font-medium text-rose-800">
                <span class="flex items-center gap-2"><x-icon name="x" /> {{ __('Customer cancelled') }}</span>
                <x-icon name="chevron-right" class="shrink-0 transition-transform duration-300 ease-soft group-open:rotate-90" />
            </summary>
            <form method="POST" action="{{ route('tech.jobs.cancel', $booking) }}" class="mt-4 space-y-3" data-hold="{{ __('Cancel this job? No fee is charged.') }}">
                @csrf
                <label for="cancel-reason" class="label">{{ __('What happened?') }}</label>
                <input type="text" id="cancel-reason" name="reason" class="input" maxlength="255" required placeholder="{{ __('e.g. did not agree to the price') }}">
                <button type="submit" class="btn btn-danger w-full">{{ __('Cancel job') }}</button>
            </form>
        </details>
    @endif

    @if ($status === BookingStatus::Completed && $report)
        <section class="card mt-4">
            <h2 class="mb-2 text-lg font-semibold">{{ __('Job report') }}</h2>
            @include('partials.job-report-summary', ['booking' => $booking])
            @php($stickers = $booking->unit?->activeStickers->whereNotNull('batch_no') ?? collect())
            @if ($stickers->isNotEmpty())
                <p class="mt-3 text-sm"><span class="text-slate-600">{{ __('QR sticker on the unit:') }}</span> <span class="font-mono">{{ $stickers->pluck('short_code')->join(', ') }}</span></p>
            @endif
        </section>
    @endif
@endsection
