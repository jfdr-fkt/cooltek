@extends('layouts.staff')

@section('title', 'New booking')

@section('content')
    <x-back :href="url()->previous() !== url()->current() ? url()->previous() : route('admin.today')" />

    <h1 class="text-2xl font-semibold">New booking</h1>
    <p class="font-semibold text-slate-600">From a phone call or Messenger</p>

    <div class="mt-4">
        <x-error-summary />
    </div>

    <form method="POST" action="{{ route('admin.bookings.store') }}" class="space-y-4">
        @csrf

        <div class="card space-y-5">
            <fieldset>
                <legend class="label">They contacted us by</legend>
                <div class="grid grid-cols-2 gap-2">
                    @foreach (['call' => ['Phone call', 'phone'], 'messenger' => ['Messenger', 'message']] as $value => [$label, $icon])
                        <div>
                            <input type="radio" class="peer sr-only" id="source-{{ $value }}" name="source" value="{{ $value }}" @checked(old('source', 'call') === $value) required>
                            <label for="source-{{ $value }}" class="choice"><x-icon :name="$icon" class="h-5 w-5" /> {{ $label }}</label>
                        </div>
                    @endforeach
                </div>
            </fieldset>

            <fieldset>
                <legend class="label">Service</legend>
                <div class="space-y-2">
                    @foreach ($services as $service)
                        <div>
                            <input type="radio" class="peer sr-only" id="service-{{ $service->service_type_id }}" name="service_type_id" value="{{ $service->service_type_id }}"
                                   @checked((int) old('service_type_id', $services->first()->service_type_id) === $service->service_type_id) required>
                            <label for="service-{{ $service->service_type_id }}" class="option min-h-14 py-2.5">
                                <span class="option-icon h-9 w-9"><x-icon :name="$service->icon()" class="h-5 w-5" /></span>
                                <span class="min-w-0 flex-1 font-semibold">{{ $service->type_name }}</span>
                                <span class="option-mark" aria-hidden="true"><x-icon name="check" class="h-4 w-4" /></span>
                            </label>
                        </div>
                    @endforeach
                </div>
                <x-field-error name="service_type_id" />
            </fieldset>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="area_id" class="label">Town</label>
                    <select id="area_id" name="area_id" class="input" required>
                        <option value="">Choose…</option>
                        @foreach ($areas as $area)
                            <option value="{{ $area->area_id }}" @selected((int) old('area_id') === $area->area_id)>{{ $area->area_name }}{{ $area->servicing_covered ? '' : ' (install only)' }}</option>
                        @endforeach
                    </select>
                    <x-field-error name="area_id" />
                </div>
                <div>
                    <label for="units_count" class="label">Units</label>
                    <input type="number" id="units_count" name="units_count" class="input" inputmode="numeric" min="1" max="{{ config('cooltek.booking.max_units') }}" value="{{ old('units_count', 1) }}" required>
                    <x-field-error name="units_count" />
                </div>
            </div>

            <div>
                <label for="preferred_date" class="label">Day they want</label>
                <input type="date" id="preferred_date" name="preferred_date" class="input" required min="{{ now()->format('Y-m-d') }}" value="{{ old('preferred_date') }}">
                <x-field-error name="preferred_date" />
            </div>
        </div>

        <div class="card space-y-5">
            <div>
                <label for="full_name" class="label">Customer name</label>
                <input type="text" id="full_name" name="full_name" class="input" maxlength="100" value="{{ old('full_name') }}" required>
                <x-field-error name="full_name" />
            </div>

            <div>
                <label for="contact_number" class="label">Mobile number</label>
                <input type="tel" id="contact_number" name="contact_number" class="input" inputmode="tel" placeholder="0917 123 4567" maxlength="16" value="{{ old('contact_number') }}" required>
                <x-field-error name="contact_number" />
            </div>

            <div>
                <label for="service_address" class="label">Address</label>
                <textarea id="service_address" name="service_address" class="input" rows="2" maxlength="255" placeholder="House no., street or purok, barangay, landmark" required>{{ old('service_address') }}</textarea>
                <x-field-error name="service_address" />
            </div>

            <div>
                <label for="problem_description" class="label">Notes <span class="font-normal text-slate-600">(optional)</span></label>
                <textarea id="problem_description" name="problem_description" class="input" rows="2" maxlength="1000">{{ old('problem_description') }}</textarea>
            </div>

            <div class="flex items-start gap-3 rounded-xl bg-slate-100 p-3">
                <input type="checkbox" id="consent_verbal" name="consent_verbal" value="1" class="check" @checked(old('consent_verbal')) required>
                <label for="consent_verbal" class="font-semibold">Customer agreed to share these details and was told about the Privacy Policy.</label>
            </div>
            <x-field-error name="consent_verbal" />
        </div>

        <button type="submit" class="btn btn-primary btn-lg w-full"><x-icon name="check" /> Save booking</button>
    </form>
@endsection
