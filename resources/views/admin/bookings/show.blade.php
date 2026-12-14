@extends('layouts.staff')

@section('title', 'Booking '.$booking->reference_code)

@use('App\Enums\BookingStatus')
@use('App\Enums\DayLevel')
@use('App\Models\Booking')
@use('App\Support\PhoneNumber')

@php
    $status = $booking->status;
    $dayLevel = DayLevel::worst(...array_column($dayInfos, 'level'));
    $crew = $booking->technicians->pluck('user_id')->all();
    $isNew = in_array($status, [BookingStatus::Pending, BookingStatus::Waitlisted], true);
    $onSchedule = in_array($status, [BookingStatus::Confirmed, BookingStatus::Scheduled, BookingStatus::Delayed], true);
    $phone = $booking->customer->contact_number;
    $back = $isNew ? route('admin.requests.index', $status === BookingStatus::Waitlisted ? ['tab' => 'waitlist'] : []) : route('admin.schedule', ['date' => $booking->effectiveDate()->format('Y-m-d')]);
@endphp

@section('content')
    <x-back :href="$back" :label="$isNew ? __('Requests') : __('Schedule')" />

    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold">{{ $booking->customer->full_name }}</h1>
            <p class="font-mono text-slate-600">{{ $booking->reference_code }}</p>
            <a href="{{ route('admin.customers.show', $booking->customer) }}" class="link text-sm">{{ __('Customer record') }}</a>
        </div>
        <x-status-badge :status="$status" class="text-sm" />
    </div>

    <x-error-summary />

    @if ($phone && ! $status->isFinal())
        <div class="mt-4 grid grid-cols-2 gap-2">
            <a href="tel:{{ $phone }}" class="btn btn-primary"><x-icon name="phone" /> {{ __('Call') }}</a>
            <a href="{{ $booking->mapUrl() }}" class="btn btn-secondary" target="_blank" rel="noopener noreferrer">
                <x-icon name="map-pin" /> {{ __('Map') }}<span class="sr-only"> {{ __('(opens Google Maps in a new tab)') }}</span>
            </a>
        </div>
    @endif

    {{-- The job at a glance --}}
    <section class="card mt-4" aria-labelledby="details-heading">
        <h2 id="details-heading" class="sr-only">{{ __('Details') }}</h2>
        <ul class="space-y-3">
            @foreach ($booking->services as $service)
                <li class="flex items-center gap-3">
                    <span class="list-icon"><x-icon :name="$service->icon()" /></span>
                    <span>{{ $service->type_name }} · {{ Booking::unitsText($service->pivot->units_count) }}</span>
                </li>
            @endforeach
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon name="calendar" /></span>
                <span>
                    @if ($booking->scheduled_date)
                        <span class="block">{{ $booking->scheduled_date->translatedFormat('D, M j') }} · {{ $booking->timeLabel() }}</span>
                        <span class="block text-sm text-slate-600">{{ __('Asked for :day', ['day' => $booking->preferred_date->translatedFormat('D, M j')]) }}</span>
                    @else
                        <span class="block">{{ __('Asked for :day', ['day' => $booking->preferred_date->translatedFormat('D, M j')]) }}</span>
                    @endif
                </span>
            </li>
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon name="map-pin" /></span>
                <span class="min-w-0">
                    <span class="block">{{ $booking->service_address }}</span>
                    <span class="block text-sm text-slate-600">{{ collect([$booking->barangay?->barangay_name, $booking->area->locality ?? $booking->area->area_name])->filter()->join(', ') }}</span>
                    @if ($booking->pin())
                        <span class="block text-sm font-medium text-emerald-800">{{ __('Pinned on the map: Map opens the exact place.') }}</span>
                    @endif
                </span>
            </li>
            @if ($phone)
                <li class="flex items-center gap-3">
                    <span class="list-icon"><x-icon name="phone" /></span>
                    <span>{{ PhoneNumber::format($phone) }}</span>
                </li>
            @endif
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon name="user" /></span>
                <span>{{ $booking->technicians->pluck('full_name')->join(', ') ?: __('No technician yet') }}</span>
            </li>
            {{-- Before the job, a unit can only come from the customer scanning its QR sticker (with the owner's number). --}}
            @if ($booking->unit && $status !== BookingStatus::Completed)
                <li class="flex items-center gap-3">
                    <span class="list-icon"><x-icon name="aircon" /></span>
                    <span class="min-w-0">
                        <span class="block">{{ $booking->unit->label() }}</span>
                        <span class="block text-sm text-slate-600">{{ __('Repeat customer: booked from this aircon\'s QR code') }}</span>
                    </span>
                </li>
            @endif
        </ul>

        @if ($booking->problem_description)
            <div class="mt-4 rounded-xl bg-amber-50 p-3 ring-1 ring-amber-200">
                <p class="text-sm font-semibold text-amber-900">{{ __('Customer says') }}</p>
                <p class="whitespace-pre-line">{{ $booking->problem_description }}</p>
            </div>
        @endif
        @if ($booking->admin_note)
            <div class="mt-3 rounded-xl bg-slate-100 p-3">
                <p class="text-sm font-semibold text-slate-700">{{ __('Staff note') }}</p>
                <p>{{ $booking->admin_note }}</p>
            </div>
        @endif

        <p class="mt-4 text-sm text-slate-600">
            {{ __('Received :when via :source', ['when' => $booking->created_at->translatedFormat('M j, g:i A'), 'source' => $booking->source->label()]) }}@if ($booking->confirmedBy) {{ __('· confirmed by :name', ['name' => $booking->confirmedBy->full_name]) }}@endif
        </p>
    </section>

    {{-- Only a day that is Full or Not available needs the staff's attention --}}
    @if (! $status->isFinal() && $dayLevel->needsOverride())
        <section class="mt-4 rounded-2xl bg-amber-50 p-4 ring-1 ring-amber-300" aria-labelledby="day-heading">
            <h2 id="day-heading" class="flex items-center gap-2 font-semibold text-amber-950">
                <x-icon name="calendar" class="h-5 w-5 shrink-0" /> {{ __(':day is :level', ['day' => $booking->effectiveDate()->translatedFormat('l, M j'), 'level' => mb_strtolower($dayLevel->label())]) }}
            </h2>
            <ul class="mt-1.5 space-y-1 text-sm text-amber-950">
                @foreach ($booking->services as $service)
                    @php($info = $dayInfos[$service->service_type_id])
                    @continue(! $info['level']->needsOverride())
                    <li>
                        <span class="font-semibold">{{ $service->type_name }}:</span>
                        @if ($info['overridden'])
                            {{ __('marked :mark by the administrator', ['mark' => mb_strtolower($info['level']->markLabel())]) }}{{ $info['note'] ? ' ('.$info['note'].')' : '' }}
                        @elseif ($info['level'] === DayLevel::Closed)
                            {{ __('customers cannot book on :day', ['day' => $booking->effectiveDate()->translatedFormat('l')]) }}
                        @else
                            {{ __(':load of about :guide already booked', ['load' => $info['load'], 'guide' => $info['guide']]) }}
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- New request: confirm, waitlist or decline --}}
    @if ($isNew)
        <section class="card mt-4 ring-2 ring-brand-600" aria-labelledby="confirm-heading">
            <h2 id="confirm-heading" class="text-lg font-semibold">{{ __('Accept this job') }}</h2>
            <form method="POST" action="{{ route('admin.bookings.confirm', $booking) }}" class="mt-3 space-y-4">
                @csrf
                {{-- Side by side from tablets up; on phones each gets the full width, so no date is cut off. --}}
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="scheduled_date" class="label">{{ __('Day') }}</label>
                        <input type="date" id="scheduled_date" name="scheduled_date" class="input" required
                               min="{{ now()->format('Y-m-d') }}" value="{{ old('scheduled_date', max($booking->preferred_date->format('Y-m-d'), now()->format('Y-m-d'))) }}">
                        <x-field-error name="scheduled_date" />
                    </div>
                    <div>
                        <label for="scheduled_time" class="label">{{ __('Time') }}</label>
                        <input type="time" id="scheduled_time" name="scheduled_time" class="input" required step="900" value="{{ old('scheduled_time', '09:00') }}">
                        <x-field-error name="scheduled_time" />
                    </div>
                </div>
                <fieldset>
                    <legend class="label">{{ __('Technicians') }} <span class="font-normal text-slate-600">{{ __('(one or more, or decide later)') }}</span></legend>
                    <x-crew-picker :staff="$staff" :selected="old('technician_ids', [])" prefix="confirm-crew" />
                    <x-field-error name="technician_ids" />
                    <x-field-error name="technician_ids.*" />
                </fieldset>

                <input type="hidden" name="override" value="0">
                @if ($dayLevel->needsOverride() || $errors->has('override'))
                    <div class="flex items-start gap-3 rounded-xl bg-amber-50 p-3 ring-1 ring-amber-300">
                        <input type="checkbox" id="override" name="override" value="1" class="check" @checked(old('override'))>
                        <label for="override" class="font-medium text-amber-950">{{ $dayLevel->needsOverride() ? __('The day is :level. Accept anyway.', ['level' => mb_strtolower($dayLevel->label())]) : __('Accept anyway') }}</label>
                    </div>
                    <x-field-error name="override" />
                @endif

                <button type="submit" class="btn btn-success btn-lg w-full"><x-icon name="check" /> {{ __('Confirm booking') }}</button>
            </form>
        </section>

        @if ($status === BookingStatus::Pending)
            <form method="POST" action="{{ route('admin.bookings.waitlist', $booking) }}" class="mt-3">
                @csrf
                <button type="submit" class="btn btn-secondary w-full"><x-icon name="hourglass" /> {{ __('Put on waiting list') }}</button>
            </form>
        @endif

        <details class="card group mt-3" @if ($errors->has('reason')) open @endif>
            <summary class="flex cursor-pointer list-none items-center justify-between font-medium text-rose-800">
                <span class="flex items-center gap-2"><x-icon name="x" /> {{ __('Decline request') }}</span>
                <x-icon name="chevron-right" class="shrink-0 transition-transform duration-300 ease-soft group-open:rotate-90" />
            </summary>
            <form method="POST" action="{{ route('admin.bookings.decline', $booking) }}" class="mt-4 space-y-3" data-hold="{{ __('Decline this request?') }}">
                @csrf
                <label for="decline-reason" class="label">{{ __('Reason') }}</label>
                <input type="text" id="decline-reason" name="reason" class="input" maxlength="255" required placeholder="{{ __('e.g. outside our area') }}">
                <x-field-error name="reason" />
                <button type="submit" class="btn btn-danger w-full">{{ __('Decline') }}</button>
            </form>
        </details>
    @endif

    {{-- On the schedule: technician, move, cancel --}}
    @if ($onSchedule)
        <section @class(['card mt-4', 'ring-2 ring-rose-400' => $crew === []]) aria-labelledby="assign-heading">
            <h2 id="assign-heading" class="text-lg font-semibold">{{ $crew === [] ? __('Pick the technicians') : __('Technicians') }}</h2>
            <form method="POST" action="{{ route('admin.bookings.assign', $booking) }}" class="mt-3 space-y-3">
                @csrf
                <fieldset>
                    <legend class="sr-only">{{ __('Technicians for this job') }}</legend>
                    <x-crew-picker :staff="$staff" :selected="old('technician_ids', $crew)" prefix="assign-crew" />
                </fieldset>
                <x-field-error name="technician_ids" />
                <x-field-error name="technician_ids.*" />
                <input type="hidden" name="override" value="0">
                @if ($errors->has('crew_clash'))
                    <div class="flex items-start gap-3 rounded-xl bg-amber-50 p-3 ring-1 ring-amber-300">
                        <input type="checkbox" id="crew-override" name="override" value="1" class="check">
                        <label for="crew-override" class="font-medium text-amber-950">{{ __('Assign anyway') }}</label>
                    </div>
                    <x-field-error name="crew_clash" />
                @endif
                <button type="submit" class="btn btn-primary w-full">{{ __('Save') }}</button>
            </form>
        </section>

        <details class="card group mt-3" @if ($errors->has('override')) open @endif>
            <summary class="flex cursor-pointer list-none items-center justify-between font-medium">
                <span class="flex items-center gap-2"><x-icon name="calendar" class="text-brand-700" /> {{ __('Move to another day or time') }}</span>
                <x-icon name="chevron-right" class="shrink-0 transition-transform duration-300 ease-soft group-open:rotate-90" />
            </summary>
            <form method="POST" action="{{ route('admin.bookings.reschedule', $booking) }}" class="mt-4 space-y-4">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="re-date" class="label">{{ __('Day') }}</label>
                        <input type="date" id="re-date" name="scheduled_date" class="input" required min="{{ now()->format('Y-m-d') }}" value="{{ old('scheduled_date', $booking->scheduled_date?->format('Y-m-d')) }}">
                    </div>
                    <div>
                        <label for="re-time" class="label">{{ __('Time') }}</label>
                        <input type="time" id="re-time" name="scheduled_time" class="input" required step="900" value="{{ old('scheduled_time', substr((string) $booking->scheduled_time, 0, 5)) }}">
                    </div>
                </div>
                <input type="hidden" name="override" value="0">
                @if ($errors->has('override'))
                    <div class="flex items-start gap-3 rounded-xl bg-amber-50 p-3 ring-1 ring-amber-300">
                        <input type="checkbox" id="re-override" name="override" value="1" class="check">
                        <label for="re-override" class="font-medium text-amber-950">{{ __('Move it anyway') }}</label>
                    </div>
                    <x-field-error name="override" />
                @endif
                <button type="submit" class="btn btn-primary w-full">{{ __('Save new time') }}</button>
            </form>
        </details>
    @endif

    @if ($onSchedule || $status === BookingStatus::InProgress)
        <details class="card group mt-3">
            <summary class="flex cursor-pointer list-none items-center justify-between font-medium text-rose-800">
                <span class="flex items-center gap-2"><x-icon name="x" /> {{ __('Cancel booking') }}</span>
                <x-icon name="chevron-right" class="shrink-0 transition-transform duration-300 ease-soft group-open:rotate-90" />
            </summary>
            <form method="POST" action="{{ route('admin.bookings.cancel', $booking) }}" class="mt-4 space-y-3" data-hold="{{ __('Cancel booking :code?', ['code' => $booking->reference_code]) }}">
                @csrf
                <label for="cancel-reason" class="label">{{ __('Reason') }}</label>
                <input type="text" id="cancel-reason" name="reason" class="input" maxlength="255" required placeholder="{{ __('e.g. customer called to cancel') }}">
                <button type="submit" class="btn btn-danger w-full">{{ __('Cancel booking') }}</button>
            </form>
        </details>
    @endif

    {{-- A pin added after booking, e.g. from a location the customer sent on Messenger. Needs JavaScript (the map). --}}
    @unless ($status->isFinal())
        <details class="js-only card group mt-3" @if ($errors->hasAny(['pin_lat', 'pin_lng'])) open @endif>
            <summary class="flex cursor-pointer list-none items-center justify-between font-medium">
                <span class="flex items-center gap-2"><x-icon name="map-pin" class="text-brand-700" /> {{ $booking->pin() ? __('Change map pin') : __('Set map pin') }}</span>
                <x-icon name="chevron-right" class="shrink-0 transition-transform duration-300 ease-soft group-open:rotate-90" />
            </summary>
            <form method="POST" action="{{ route('admin.bookings.pin', $booking) }}" class="mt-4 space-y-3">
                @csrf
                <x-location-pin :areas="collect([$booking->area])" :current="$booking->pin()" :area-id="$booking->area_id" :titled="false" staff />
                <button type="submit" class="btn btn-primary w-full">{{ __('Save pin') }}</button>
            </form>
        </details>
    @endunless

    {{-- Completed job --}}
    @if ($booking->report && $status === BookingStatus::Completed)
        <section class="card mt-4" aria-labelledby="report-heading">
            <h2 id="report-heading" class="mb-2 text-lg font-semibold">{{ __('Job report') }}</h2>
            @include('partials.job-report-summary', ['booking' => $booking])
        </section>
    @endif

    {{-- The unit's QR codes: turn one off (lost sticker, unit sold), or add the sticker the technician did not type. --}}
    @if ($booking->unit && $status === BookingStatus::Completed)
        @php($codes = $booking->unit->activeStickers)
        <section class="card mt-4" aria-labelledby="qr-heading">
            <h2 id="qr-heading" class="text-lg font-semibold">{{ __('QR codes for :unit', ['unit' => $booking->unit->label()]) }}</h2>
            @if ($codes->isEmpty())
                <p class="mt-1 text-slate-600">{{ __('None working now.') }}</p>
            @else
                <ul class="mt-2 divide-y divide-line">
                    @foreach ($codes as $code)
                        <li class="flex items-center gap-3 py-2">
                            <span class="min-w-0 flex-1">
                                <span class="block font-mono">{{ $code->short_code }}</span>
                                <span class="block text-sm text-slate-600">{{ $code->batch_no ? __('Sticker from sheet :sheet', ['sheet' => $code->batch_no]) : __("Shown on the customer's status page") }}</span>
                            </span>
                            <form method="POST" action="{{ route('admin.stickers.retire', $code) }}" data-hold="{{ __('Turn off :code? Scanning it will show "not found".', ['code' => $code->short_code]) }}">
                                @csrf
                                <button type="submit" class="btn btn-secondary btn-sm text-rose-800">{{ __('Turn off') }}</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif

            <form method="POST" action="{{ route('admin.bookings.sticker', $booking) }}" class="mt-3">
                @csrf
                <label for="sticker_code" class="label">{{ __('Put a sticker on it: type its code') }}</label>
                <div class="flex gap-2">
                    <input type="text" id="sticker_code" name="sticker_code" class="input min-w-0 flex-1 font-mono uppercase" maxlength="12" placeholder="{{ __('AC-4F9K2Q') }}" required
                           autocomplete="off" autocapitalize="characters" spellcheck="false" value="{{ old('sticker_code') }}"
                           @error('sticker_code') aria-invalid="true" aria-describedby="sticker_code-error" @enderror>
                    <button type="submit" class="btn btn-primary shrink-0">{{ __('Add') }}</button>
                </div>
                <x-field-error name="sticker_code" />
            </form>
        </section>
    @endif

    @if ($previousBookings->isNotEmpty())
        <section class="mt-6" aria-labelledby="history-heading">
            <h2 id="history-heading" class="section-title">{{ __('Past bookings') }}</h2>
            <ul class="list">
                @foreach ($previousBookings as $previous)
                    <li>
                        <a href="{{ route('admin.bookings.show', $previous) }}" class="list-row">
                            <span class="flex-1">
                                <span class="block">{{ $previous->services->pluck('type_name')->join(' + ') }} · {{ $previous->effectiveDate()->translatedFormat('M j, Y') }}</span>
                                <span class="block font-mono text-sm text-slate-600">{{ $previous->reference_code }}</span>
                            </span>
                            <x-status-badge :status="$previous->status" />
                            <x-icon name="chevron-right" class="text-slate-400" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
