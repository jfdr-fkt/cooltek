@extends('layouts.public')

@section('title', 'Staff login')

@section('content')
    <div class="mx-auto max-w-sm">
        <div class="mb-5 flex flex-col items-center text-center">
            <span class="flex h-16 w-16 items-center justify-center rounded-2xl bg-brand-700 text-white"><x-icon name="lock" class="h-8 w-8" /></span>
            <h1 class="mt-3 text-2xl font-extrabold">Staff login</h1>
        </div>

        <x-error-summary />

        <form method="POST" action="{{ route('login.store') }}" class="card space-y-5">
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
                    <button type="button" class="mb-1.5 font-semibold text-brand-700 underline" data-toggle-password="password" aria-pressed="false" aria-controls="password" hidden>Show</button>
                </div>
                <input type="password" id="password" name="password" class="input" autocomplete="current-password" maxlength="255" required>
                <x-field-error name="password" />
            </div>

            <button type="submit" class="btn btn-primary btn-lg w-full">Log in</button>
        </form>

        <p class="mt-4 text-center text-slate-700">Forgot it? Ask the admin to reset it.</p>
    </div>
@endsection
