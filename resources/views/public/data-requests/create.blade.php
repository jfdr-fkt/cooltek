@extends('layouts.public')

@section('title', __('Your data rights'))

@section('content')
    <h1 class="text-2xl font-semibold">{{ __('Your data rights') }}</h1>
    <p class="mt-1 text-slate-700">
        {{ __('Under the Data Privacy Act of 2012 (Republic Act No. 10173) you can ask for a copy of your personal data, ask us to correct it, or ask us to delete it. See the') }} <a class="link" href="{{ route('legal.privacy') }}">{{ __('Privacy Policy') }}</a>.
    </p>

    <div class="mt-5">
        <x-error-summary />
    </div>

    <form method="POST" action="{{ route('data-requests.store') }}" class="card space-y-5">
        @csrf
        <x-bot-trap />

        <fieldset>
            <legend class="label">{{ __('What would you like to do?') }}</legend>
            <div class="grid gap-2">
                @foreach (\App\Enums\DataRequestType::cases() as $type)
                    <div>
                        <input type="radio" class="peer sr-only" id="type-{{ $type->value }}" name="request_type" value="{{ $type->value }}"
                               @checked(old('request_type') === $type->value) required>
                        <label for="type-{{ $type->value }}" class="choice justify-start text-left">{{ $type->label() }}</label>
                    </div>
                @endforeach
            </div>
            <x-field-error name="request_type" />
        </fieldset>

        <div>
            <label for="full_name" class="label">{{ __('Your name') }}</label>
            <input type="text" id="full_name" name="full_name" class="input" autocomplete="name" maxlength="100" value="{{ old('full_name') }}" required
                   @error('full_name') aria-invalid="true" aria-describedby="full_name-error" @enderror>
            <x-field-error name="full_name" />
        </div>

        <div>
            <label for="contact_number" class="label">{{ __('Mobile number you used with the shop') }}</label>
            <input type="tel" id="contact_number" name="contact_number" class="input" autocomplete="tel" inputmode="tel" placeholder="0917 123 4567"
                   maxlength="16" value="{{ old('contact_number') }}" required
                   @error('contact_number') aria-invalid="true" aria-describedby="contact_number-error" @enderror>
            <x-field-error name="contact_number" />
        </div>

        <div>
            <label for="details" class="label">{{ __('Details') }} <span class="font-normal text-slate-600">{{ __('(optional)') }}</span></label>
            <textarea id="details" name="details" class="input" rows="3" maxlength="1000" aria-describedby="details-help">{{ old('details') }}</textarea>
            <p id="details-help" class="help">{{ __('For a correction, tell us what is wrong and what it should be.') }}</p>
            <x-field-error name="details" />
        </div>

        <p class="text-sm text-slate-700">
            {{ __('To protect you, the shop will call this number to confirm it is really you before sharing, changing or deleting anything. We aim to act within :days days. If you ask for deletion, job and payment records are kept without your name or contact details.', ['days' => config('cooltek.privacy.response_days')]) }}
        </p>

        <x-field-error name="form" />
        <button type="submit" class="btn btn-primary w-full">{{ __('Send request') }}</button>
    </form>
@endsection
