@extends('layouts.staff')

@section('title', 'Job alarm · '.$booking->timeLabel())

@use('App\Enums\AlarmResponse')
@use('App\Enums\BookingStatus')

@php
    $open = in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Scheduled, BookingStatus::Delayed], true);
    $answered = $state && $state['tone'] === 'answered';
    $crew = $booking->technicians->pluck('user_id')->all();
    $jobUrl = auth()->user()->isAdmin() ? route('admin.bookings.show', $booking) : route('tech.jobs.show', $booking);
@endphp

@section('content')
    <section class="card" aria-labelledby="alarm-heading">
        <div class="flex items-center gap-4">
            <span @class(['alarm-bell', 'is-ringing' => $open && ! $answered]) aria-hidden="true"><x-icon name="bell" class="h-7 w-7" /></span>
            <div class="min-w-0">
                <p class="text-sm text-slate-600">{{ $booking->scheduled_date->translatedFormat('l, M j') }}</p>
                <h1 id="alarm-heading" class="text-2xl leading-tight font-semibold">{{ __('Job at :time', ['time' => $booking->timeLabel()]) }}</h1>
            </div>
        </div>

        <ul class="mt-4 space-y-3">
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon name="user" /></span>
                <span class="min-w-0 font-medium">{{ $booking->customer->full_name }}</span>
            </li>
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon :name="$booking->services->first()?->icon() ?? 'aircon'" /></span>
                <span>{{ $booking->servicesLabel() }}</span>
            </li>
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon name="map-pin" /></span>
                <span class="min-w-0">{{ $booking->fullAddress() }}</span>
            </li>
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon name="users" /></span>
                <span>{{ $booking->technicians->pluck('full_name')->join(', ') ?: __('No technician yet') }}</span>
            </li>
        </ul>

        @if ($state)
            <p @class([
                'mt-4 flex items-center gap-2 rounded-xl p-3 font-medium',
                'bg-emerald-50 text-emerald-900 ring-1 ring-emerald-200' => $answered,
                'bg-amber-50 text-amber-950 ring-1 ring-amber-200' => ! $answered,
            ])>
                <x-icon :name="$answered ? 'check' : 'bell'" class="h-5 w-5 shrink-0" /> {{ $state['label'] }}
            </p>
        @endif

        <a href="{{ $jobUrl }}" class="btn btn-secondary mt-4 w-full">{{ __('Open the job') }} <x-icon name="arrow-right" /></a>
    </section>

    <x-error-summary class="mt-4" />

    @if (! $open)
        <p class="card mt-4 text-slate-700">{{ __('This job is :status, so there is nothing left to answer.', ['status' => mb_strtolower($booking->status->label())]) }}</p>
    @else
        <h2 class="section-title mt-6">{{ $answered ? __('Change the answer') : __('Answer the alarm') }}</h2>

        <form method="POST" action="{{ route('alarms.answer', $reminder) }}">
            @csrf
            <input type="hidden" name="response" value="{{ AlarmResponse::OnIt->value }}">
            <button type="submit" class="btn btn-success btn-lg w-full"><x-icon name="check" /> {{ __('On it: someone is going') }}</button>
        </form>

        <details class="card group mt-3" @if ($errors->hasAny(['time', 'note'])) open @endif>
            <summary class="flex cursor-pointer list-none items-center justify-between font-medium">
                <span class="flex items-center gap-2"><x-icon name="clock" class="text-brand-700" /> {{ __('Delay to a later time') }}</span>
                <x-icon name="chevron-right" class="shrink-0 transition-transform duration-300 ease-soft group-open:rotate-90" />
            </summary>
            <form method="POST" action="{{ route('alarms.answer', $reminder) }}" class="mt-4 space-y-4">
                @csrf
                <input type="hidden" name="response" value="{{ AlarmResponse::Delay->value }}">
                <div>
                    <label for="time" class="label">{{ __('New time') }}</label>
                    <input type="time" id="time" name="time" class="input" step="900" required min="{{ $booking->scheduled_time }}" value="{{ old('time') }}">
                    <x-field-error name="time" />
                </div>
                <div>
                    <label for="note" class="label">{{ __('Why') }} <span class="font-normal text-slate-600">{{ __('(to tell the customer)') }}</span></label>
                    <input type="text" id="note" name="note" class="input" maxlength="150" required placeholder="{{ __('e.g. previous job is taking longer') }}" value="{{ old('note') }}">
                    <x-field-error name="note" />
                </div>
                <button type="submit" class="btn btn-primary w-full">{{ __('Move the job') }}</button>
            </form>
        </details>

        @if (auth()->user()->isAdmin())
            <details class="card group mt-3" @if ($errors->has('technician_ids') || $errors->has('technician_ids.*')) open @endif>
                <summary class="flex cursor-pointer list-none items-center justify-between font-medium">
                    <span class="flex items-center gap-2"><x-icon name="users" class="text-brand-700" /> {{ __('Send a technician') }}</span>
                    <x-icon name="chevron-right" class="shrink-0 transition-transform duration-300 ease-soft group-open:rotate-90" />
                </summary>
                <form method="POST" action="{{ route('alarms.answer', $reminder) }}" class="mt-4 space-y-3">
                    @csrf
                    <input type="hidden" name="response" value="{{ AlarmResponse::SendTech->value }}">
                    <fieldset>
                        <legend class="label">{{ __('Who goes') }}</legend>
                        <x-crew-picker :staff="$staff" :selected="old('technician_ids', $crew)" prefix="alarm-crew" />
                    </fieldset>
                    <x-field-error name="technician_ids" />
                    <x-field-error name="technician_ids.*" />
                    <button type="submit" class="btn btn-primary w-full">{{ __('Send') }}</button>
                </form>
            </details>
        @endif
    @endif
@endsection
