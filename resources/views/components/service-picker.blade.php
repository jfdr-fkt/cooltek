@props(['services', 'selected' => [], 'compact' => false])

{{--
    The services of one visit: tick one or several, each with its own number of units
    (services[] and units[id]), e.g. cleaning of the old units and installation of new ones.
    A service's units show once it is ticked (CSS, so this works without JavaScript too);
    app.js switches off the units of services left unticked, so they are not sent.
--}}
@php
    $selected = array_map('intval', (array) $selected);
    $maxUnits = config('cooltek.booking.max_units');
@endphp

<div {{ $attributes->class(['space-y-2.5']) }} data-service-picker>
    @foreach ($services as $service)
        @php
            $id = $service->service_type_id;
            $unitsField = 'units.'.$id;
        @endphp
        <div>
            <input type="checkbox" class="peer sr-only" name="services[]" id="service-{{ $id }}" value="{{ $id }}"
                   data-name="{{ $service->type_name }}" data-install="{{ $service->isInstallation() ? '1' : '0' }}"
                   @checked(in_array($id, $selected, true))>
            <label for="service-{{ $id }}" @class(['option', 'min-h-14 py-2.5' => $compact])>
                <span @class(['option-icon', 'h-9 w-9' => $compact])><x-icon :name="$service->icon()" :class="$compact ? 'h-5 w-5' : ''" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold">{{ __($service->type_name) }}</span>
                    @if (! $compact && $service->description)
                        <span class="block text-sm text-slate-600">{{ __($service->description) }}</span>
                    @endif
                </span>
                <span class="option-mark" aria-hidden="true"><x-icon name="check" class="h-4 w-4" /></span>
            </label>
            <div class="option-units" data-units-for="{{ $id }}">
                <label for="units-{{ $id }}" class="label">
                    {{ $service->isInstallation() ? __('How many units to install?') : __('How many aircon units for :service?', ['service' => mb_strtolower(__($service->type_name))]) }}
                </label>
                <div class="stepper" data-stepper>
                    <button type="button" class="stepper-btn js-only" data-step-by="-1" aria-label="{{ __('One less') }}"><x-icon name="minus" /></button>
                    <input type="number" id="units-{{ $id }}" name="units[{{ $id }}]" class="input w-24 text-center text-xl font-semibold" inputmode="numeric"
                           min="1" max="{{ $maxUnits }}" value="{{ old($unitsField, 1) }}" required
                           @error($unitsField) aria-invalid="true" aria-describedby="units-{{ $id }}-error" @enderror>
                    <button type="button" class="stepper-btn js-only" data-step-by="1" aria-label="{{ __('One more') }}"><x-icon name="plus" /></button>
                </div>
                <x-field-error :name="$unitsField" />
            </div>
        </div>
    @endforeach
</div>
<x-field-error name="services" />
<x-field-error name="services.*" />
