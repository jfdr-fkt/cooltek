@extends('layouts.public')

@section('title', 'Track my booking')

@section('content')
    <h1 class="text-2xl font-extrabold">Track my booking</h1>

    <div class="mt-4">
        <x-error-summary />
    </div>

    <form method="POST" action="{{ route('track.lookup') }}" class="card space-y-5">
        @csrf
        <div>
            <label for="reference_code" class="label">Booking code</label>
            <input type="text" id="reference_code" name="reference_code" class="input font-mono text-xl tracking-widest uppercase"
                   placeholder="CT-4F9K2Q" maxlength="12" autocomplete="off" autocapitalize="characters" spellcheck="false"
                   value="{{ old('reference_code') }}" required
                   @error('reference_code') aria-invalid="true" aria-describedby="reference_code-error" @enderror>
            <x-field-error name="reference_code" />
        </div>
        <div>
            <label for="contact_number" class="label">Mobile number you used</label>
            <input type="tel" id="contact_number" name="contact_number" class="input" inputmode="tel" autocomplete="tel"
                   placeholder="0917 123 4567" maxlength="16" value="{{ old('contact_number') }}" required
                   @error('contact_number') aria-invalid="true" aria-describedby="contact_number-error" @enderror>
            <x-field-error name="contact_number" />
        </div>
        <x-field-error name="form" />
        <button type="submit" class="btn btn-primary btn-lg w-full"><x-icon name="search" /> Find my booking</button>
    </form>
@endsection
