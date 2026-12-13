@extends('layouts.staff')

@section('title', __('Edit customer'))

@section('content')
    <x-back :href="route('admin.customers.show', $customer)" :label="$customer->full_name" />
    <h1 class="text-2xl font-semibold">{{ __('Edit customer') }}</h1>

    <x-error-summary />

    <form method="POST" action="{{ route('admin.customers.update', $customer) }}" class="mt-4 space-y-5">
        @csrf
        @method('PUT')

        <div class="card space-y-5">
            <div>
                <label for="full_name" class="label">{{ __('Customer name') }}</label>
                <input type="text" id="full_name" name="full_name" class="input" maxlength="100" autocomplete="off" required value="{{ old('full_name', $customer->full_name) }}">
                <x-field-error name="full_name" />
            </div>

            <div>
                <label for="contact_number" class="label">{{ __('Mobile number') }}</label>
                <input type="tel" id="contact_number" name="contact_number" class="input" inputmode="tel" placeholder="0917 123 4567" maxlength="16" autocomplete="off" required
                       value="{{ old('contact_number', $customer->contact_number) }}">
                <x-field-error name="contact_number" />
            </div>

            <div>
                <label for="area_id" class="label">{{ __('Town') }}</label>
                <x-select id="area_id" name="area_id" class="input" required>
                    @foreach ($areas as $area)
                        <option value="{{ $area->area_id }}" @selected((int) old('area_id', $customer->area_id) === $area->area_id)>{{ $area->area_name }}</option>
                    @endforeach
                </x-select>
                <x-field-error name="area_id" />
            </div>

            <div>
                <label for="address" class="label">{{ __('Address') }} <span class="font-normal text-slate-600">{{ __('(optional)') }}</span></label>
                <input type="text" id="address" name="address" class="input" maxlength="255" autocomplete="off" value="{{ old('address', $customer->address) }}">
                <x-field-error name="address" />
            </div>
        </div>

        <p class="text-sm text-slate-600">{{ __('Bookings keep the address they were made with. This changes the customer record only.') }}</p>

        <button type="submit" class="btn btn-primary btn-lg w-full"><x-icon name="check" /> {{ __('Save changes') }}</button>
    </form>
@endsection
