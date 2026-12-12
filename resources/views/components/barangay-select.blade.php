@props(['areas'])

{{--
    Barangay of the chosen town, so the address always matches the town picked.
    Every town's list is here, grouped by town, so it works without JavaScript; app.js keeps
    only the chosen town's barangays and hides the field for a place without a list ("Other
    location", whose address is typed in full).
--}}
@php
    $oldArea = $areas->firstWhere('area_id', (int) old('area_id'));
    $hidden = $oldArea && $oldArea->barangays->isEmpty();
@endphp

<div data-barangay-field @if ($hidden) hidden @endif>
    <label for="barangay_id" class="label">{{ __('Barangay in') }} <span data-place>{{ $oldArea?->locality ?? __('your town') }}</span></label>
    <span class="select-wrap">
        <select id="barangay_id" name="barangay_id" class="input select-input" data-barangays
                @error('barangay_id') aria-invalid="true" aria-describedby="barangay_id-error" @enderror>
            <option value="">{{ __('Choose your barangay') }}</option>
            @foreach ($areas as $area)
                @if ($area->barangays->isNotEmpty())
                    <optgroup label="{{ $area->area_name }}" data-area="{{ $area->area_id }}">
                        @foreach ($area->barangays as $barangay)
                            <option value="{{ $barangay->barangay_id }}" @selected((int) old('barangay_id') === $barangay->barangay_id)>{{ $barangay->barangay_name }}</option>
                        @endforeach
                    </optgroup>
                @endif
            @endforeach
        </select>
        <svg class="select-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6" /></svg>
    </span>
    <x-field-error name="barangay_id" />
</div>
