@extends('layouts.public')

@section('title', __('Track my booking'))

@section('content')
    <h1 class="text-[1.75rem] leading-tight font-semibold">{{ __('Track my booking') }}</h1>
    <p class="mt-1 text-slate-600">{{ __('Use the code you got after booking and the same mobile number.') }}</p>

    <div class="mt-5">
        <x-error-summary />
    </div>

    <form method="POST" action="{{ route('track.lookup') }}" class="space-y-5">
        @csrf
        <div>
            <label for="reference_code" class="label">{{ __('Booking code') }}</label>
            <input type="text" id="reference_code" name="reference_code" class="input font-mono text-xl tracking-widest uppercase"
                   placeholder="{{ __('CT-4F9K2Q') }}" maxlength="12" autocomplete="off" autocapitalize="characters" spellcheck="false"
                   value="{{ old('reference_code') }}" required
                   @error('reference_code') aria-invalid="true" aria-describedby="reference_code-error" @enderror>
            <x-field-error name="reference_code" />
        </div>
        <div>
            <label for="contact_number" class="label">{{ __('Mobile number you used') }}</label>
            <input type="tel" id="contact_number" name="contact_number" class="input" inputmode="tel" autocomplete="tel"
                   placeholder="0917 123 4567" maxlength="16" value="{{ old('contact_number') }}" required
                   @error('contact_number') aria-invalid="true" aria-describedby="contact_number-error" @enderror>
            <x-field-error name="contact_number" />
        </div>
        <x-field-error name="form" />
        <button type="submit" class="btn btn-primary btn-lg w-full"><x-icon name="search" /> {{ __('Find my booking') }}</button>
    </form>

    <p class="mt-6 text-center text-slate-600">
        {{ __('Not booked yet?') }} <a href="{{ route('booking.create') }}" class="link">{{ __('Book a service') }}</a>
    </p>
@endsection
