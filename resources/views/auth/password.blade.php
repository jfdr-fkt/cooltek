@extends('layouts.staff')

@section('title', __('Change password'))

@section('content')
    <div class="mx-auto max-w-md">
        @unless ($forced)
            <x-back :href="route('menu')" :label="__('More')" class="lg:hidden" />
        @endunless

        <h1 class="text-2xl font-semibold">{{ $forced ? __('Make your own password') : __('Change password') }}</h1>
        @if ($forced)
            <p class="mt-2 flex items-start gap-2 rounded-2xl bg-amber-50 p-3 font-semibold text-amber-950 ring-1 ring-amber-300">
                <x-icon name="lock" class="text-amber-700" /> {{ __('First, replace your temporary password.') }}
            </p>
        @endif

        <div class="mt-4">
            <x-error-summary />
        </div>

        <form method="POST" action="{{ route('password.update') }}" class="card space-y-5">
            @csrf
            @method('PUT')

            <div>
                <label for="current_password" class="label">{{ $forced ? __('Temporary password') : __('Current password') }}</label>
                <input type="password" id="current_password" name="current_password" class="input" autocomplete="current-password" required
                       @error('current_password') aria-invalid="true" aria-describedby="current_password-error" @enderror>
                <x-field-error name="current_password" />
            </div>

            <div>
                <label for="password" class="label">{{ __('New password') }}</label>
                <input type="password" id="password" name="password" class="input" autocomplete="new-password" minlength="10" required
                       placeholder="{{ __('10+ characters, letters and numbers') }}"
                       @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                <x-field-error name="password" />
            </div>

            <div>
                <label for="password_confirmation" class="label">{{ __('New password again') }}</label>
                <input type="password" id="password_confirmation" name="password_confirmation" class="input" autocomplete="new-password" required>
            </div>

            <button type="submit" class="btn btn-primary btn-lg w-full">{{ __('Save password') }}</button>
        </form>
    </div>
@endsection
