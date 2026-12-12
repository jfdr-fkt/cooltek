@extends('layouts.staff')

@section('title', __('New booking'))

@use('App\Support\BookingWindow')

@section('content')
    <x-back :href="url()->previous() !== url()->current() ? url()->previous() : route('admin.today')" />

    <h1 class="text-2xl font-semibold">{{ __('New booking') }}</h1>
    <p class="font-semibold text-slate-600">{{ __('From a phone call or Messenger') }}</p>

    <div class="mt-4">
        <x-error-summary />
    </div>

    <form method="POST" action="{{ route('admin.bookings.store') }}" class="space-y-4">
        @csrf

        <div class="card space-y-5">
            <fieldset>
                <legend class="label">{{ __('They contacted us by') }}</legend>
                <div class="grid grid-cols-2 gap-2">
                    @foreach (['call' => [__('Phone call'), 'phone'], 'messenger' => [__('Messenger'), 'message']] as $value => [$label, $icon])
                        <div>
                            <input type="radio" class="peer sr-only" id="source-{{ $value }}" name="source" value="{{ $value }}" @checked(old('source', 'call') === $value) required>
                            <label for="source-{{ $value }}" class="choice"><x-icon :name="$icon" class="h-5 w-5" /> {{ $label }}</label>
                        </div>
                    @endforeach
                </div>
            </fieldset>

            <fieldset>
                <legend class="label">{{ __('Services') }} <span class="font-normal text-slate-600">{{ __('(tick all they need)') }}</span></legend>
                <x-service-picker :services="$services" :selected="old('services', [$services->first()?->service_type_id])" compact />
            </fieldset>

            <div>
                <label for="preferred_date" class="label">{{ __('Day they want') }} <span class="font-normal text-slate-600">{{ __('(up to :period ahead)', ['period' => BookingWindow::aheadLabel()]) }}</span></label>
                <input type="date" id="preferred_date" name="preferred_date" class="input" required
                       min="{{ now()->format('Y-m-d') }}" max="{{ BookingWindow::lastDay()->format('Y-m-d') }}" value="{{ old('preferred_date') }}">
                <x-field-error name="preferred_date" />
            </div>
        </div>

        <div class="card space-y-5">
            <div>
                <label for="full_name" class="label">{{ __('Customer name') }}</label>
                <input type="text" id="full_name" name="full_name" class="input" maxlength="100" value="{{ old('full_name') }}" required>
                <x-field-error name="full_name" />
            </div>

            <div>
                <label for="contact_number" class="label">{{ __('Mobile number') }}</label>
                <input type="tel" id="contact_number" name="contact_number" class="input" inputmode="tel" placeholder="0917 123 4567" maxlength="16" value="{{ old('contact_number') }}" required>
                <x-field-error name="contact_number" />
            </div>

            <div>
                <label for="area_id" class="label">{{ __('Town') }}</label>
                <x-select id="area_id" name="area_id" class="input" required>
                    <option value="">{{ __('Choose…') }}</option>
                    @foreach ($areas as $area)
                        <option value="{{ $area->area_id }}" data-locality="{{ $area->locality }}" data-servicing="{{ $area->servicing_covered ? '1' : '0' }}"
                                @selected((int) old('area_id') === $area->area_id)>{{ $area->area_name }}{{ $area->servicing_covered ? '' : ' ('.__('install only').')' }}</option>
                    @endforeach
                </x-select>
                <x-field-error name="area_id" />
            </div>

            <x-barangay-select :areas="$areas" />

            <x-address-field :areas="$areas" />

            <x-location-pin :areas="$areas" staff />

            <div>
                <label for="problem_description" class="label">{{ __('Notes') }} <span class="font-normal text-slate-600">{{ __('(optional)') }}</span></label>
                <textarea id="problem_description" name="problem_description" class="input" rows="2" maxlength="1000">{{ old('problem_description') }}</textarea>
            </div>

            <div class="flex items-start gap-3 rounded-xl bg-slate-100 p-3">
                <input type="checkbox" id="consent_verbal" name="consent_verbal" value="1" class="check" @checked(old('consent_verbal')) required>
                <label for="consent_verbal" class="font-semibold">{{ __('Customer agreed to share these details and was told about the Privacy Policy.') }}</label>
            </div>
            <x-field-error name="consent_verbal" />
        </div>

        <button type="submit" class="btn btn-primary btn-lg w-full"><x-icon name="check" /> {{ __('Save booking') }}</button>
    </form>
@endsection
