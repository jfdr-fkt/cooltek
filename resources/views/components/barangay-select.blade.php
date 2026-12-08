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
    <label for="barangay_id" class="label">Barangay in <span data-place>{{ $oldArea?->locality ?? 'your town' }}</span></label>
    <select id="barangay_id" name="barangay_id" class="input" data-barangays
            @error('barangay_id') aria-invalid="true" aria-describedby="barangay_id-error" @enderror>
        <option value="">Choose your barangay</option>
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
    <x-field-error name="barangay_id" />
</div>
