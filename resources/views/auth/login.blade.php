@extends('layouts.public')

@section('title', 'Staff login')
@section('manifest', 'staff.webmanifest')
@section('appTitle', 'Cooltek Staff')

@section('content')
    <div class="mx-auto max-w-sm">
        <x-back :href="route('home')" label="Back to Cooltek" />
        <h1 class="text-[1.75rem] leading-tight font-semibold">Staff login</h1>
        <p class="mt-1 text-slate-600">For {{ config('cooltek.business.short_name') }} staff only.</p>

        <div class="mt-5">
            <x-error-summary />
        </div>

        <form method="POST" action="{{ route('login.store') }}" class="space-y-5">
            @csrf
            <div>
                <label for="contact_number" class="label">Mobile number</label>
                <input type="tel" id="contact_number" name="contact_number" class="input" inputmode="tel" autocomplete="username"
                       placeholder="0912 345 6789" maxlength="16" value="{{ old('contact_number') }}" required autofocus
                       @error('contact_number') aria-invalid="true" aria-describedby="contact_number-error" @enderror>
                <x-field-error name="contact_number" />
            </div>

            <div>
                <div class="flex items-center justify-between">
                    <label for="password" class="label">Password</label>
                    <button type="button" class="js-only mb-1.5 font-medium text-brand-700 underline" data-toggle-password="password" aria-pressed="false" aria-controls="password">Show</button>
                </div>
                <input type="password" id="password" name="password" class="input" autocomplete="current-password" maxlength="255" required>
                <x-field-error name="password" />
            </div>

            <button type="submit" class="btn btn-primary btn-lg w-full">Log in</button>
        </form>

        <p class="mt-5 text-center text-slate-600">Forgot it? Ask the admin to reset it.</p>

        @include('partials.install-app', ['class' => 'mt-6'])

        {{-- A customer who tapped "Staff login" by mistake: no account is needed to book. --}}
        <div class="mt-8 rounded-2xl bg-slate-50 p-4 text-center ring-1 ring-line">
            <p class="font-medium">Not staff?</p>
            <p class="mt-0.5 text-slate-600">Customers don't need an account.</p>
            <div class="mt-3 grid gap-2 sm:grid-cols-2">
                <a href="{{ route('booking.create') }}" class="btn btn-primary">Book a service</a>
                <a href="{{ route('track.create') }}" class="btn btn-secondary">Track a booking</a>
            </div>
        </div>
    </div>
@endsection
