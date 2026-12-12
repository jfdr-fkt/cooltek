@props(['areas', 'autocomplete' => null])

{{--
    The rest of the address. In a town with a barangay list only the house, street or purok is typed
    (the barangay and town come from the lists); for a place without one ("Other location") the full
    address is. app.js switches the wording when the town changes.
--}}
@php
    $oldArea = $areas->firstWhere('area_id', (int) old('area_id'));
    $town = [__('House no., street or purok, landmark'), __('e.g. Purok 3, near the chapel')];
    $full = [__('Full address'), __('House no., street, barangay, town and province')];
    [$label, $placeholder] = $oldArea && $oldArea->barangays->isEmpty() ? $full : $town;
@endphp

<div>
    <label for="service_address" class="label" data-address-label data-town="{{ $town[0] }}" data-full="{{ $full[0] }}">{{ $label }}</label>
    <textarea id="service_address" name="service_address" class="input" rows="2" maxlength="255" required
              @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
              placeholder="{{ $placeholder }}" data-address data-town="{{ $town[1] }}" data-full="{{ $full[1] }}"
              @error('service_address') aria-invalid="true" aria-describedby="service_address-error" @enderror>{{ old('service_address') }}</textarea>
    <x-field-error name="service_address" />
</div>
