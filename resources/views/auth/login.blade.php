@extends('layouts.public')

@section('title', __('Staff login'))
@section('manifest', 'staff.webmanifest')
@section('appTitle', 'Cooltek Staff')
{{-- A staff page: the layout leaves out the customer links and the shop's Call button. --}}
@section('staff', true)

@use('App\Support\StaffApp')

@section('content')
    <div class="mx-auto max-w-sm">
        @unless (StaffApp::inApp())
            <x-back :href="route('home')" :label="__('Back to Cooltek')" />
        @else
            {{-- Logged out: app.js tells the app to drop the backup alarms it kept for the last person. --}}
            <span data-app-signed-out hidden></span>
        @endunless
        <h1 class="text-[1.75rem] leading-tight font-semibold">{{ __('Staff login') }}</h1>
        <p class="mt-1 text-slate-600">{{ __('For :shop staff only.', ['shop' => config('cooltek.business.short_name')]) }}</p>

        <div class="mt-5">
            <x-error-summary />
        </div>

        <form method="POST" action="{{ route('login.store') }}" class="space-y-5">
            @csrf
            <div>
                <label for="contact_number" class="label">{{ __('Mobile number') }}</label>
                <input type="tel" id="contact_number" name="contact_number" class="input" inputmode="tel" autocomplete="username"
                       placeholder="0912 345 6789" maxlength="16" value="{{ old('contact_number') }}" required autofocus
                       @error('contact_number') aria-invalid="true" aria-describedby="contact_number-error" @enderror>
                <x-field-error name="contact_number" />
            </div>

            <div>
                <div class="flex items-center justify-between">
                    <label for="password" class="label">{{ __('Password') }}</label>
                    <button type="button" class="js-only mb-1.5 font-medium text-brand-700 underline" data-toggle-password="password" aria-pressed="false" aria-controls="password">{{ __('Show') }}</button>
                </div>
                <input type="password" id="password" name="password" class="input" autocomplete="current-password" maxlength="255" required>
                <x-field-error name="password" />
            </div>

            <button type="submit" class="btn btn-primary btn-lg w-full">{{ __('Log in') }}</button>
        </form>

        <p class="mt-5 text-center text-slate-600">{{ __('Forgot it? Ask the admin to reset it.') }}</p>

        @include('partials.install-app', ['class' => 'mt-6'])
    </div>
@endsection
