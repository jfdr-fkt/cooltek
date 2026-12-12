@props(['areas', 'staff' => false, 'current' => null, 'areaId' => null, 'titled' => true])

@use('App\Support\MapPin')

{{--
    Optional map pin of the house, so the technician's Directions lead to the door instead of a guess from
    the address. The map (Leaflet with OpenStreetMap tiles) only loads when "Open the map" is tapped, so the
    form stays light. The pin is the middle of the map: moving the map sets it (resources/js/pin-map.js).
    Needs JavaScript; without it the typed address is used as before.

    On a booking's page staff pass the saved pin ($current) and the booking's town ($areaId), which has no
    Town field to read; a form sent back with an error shows what was sent instead.
--}}
@php
    $pin = old('pin_lat') !== null || old('pin_lng') !== null ? MapPin::fromInput(old('pin_lat'), old('pin_lng')) : $current;
    $hint = $staff
        ? __('If they sent their location on Messenger, paste it below or move the map to their house.')
        : __('So the technician finds your house. Only the shop sees it.');
@endphp

<div class="js-only" data-pin-picker data-pinned="{{ $pin ? '1' : '0' }}"
     data-tiles="{{ config('cooltek.map.tiles') }}" data-attribution="{{ config('cooltek.map.attribution') }}"
     data-start="{{ json_encode(config('cooltek.map.start')) }}" data-towns="{{ json_encode(MapPin::townStarts($areas)) }}"
     data-bounds="{{ json_encode(MapPin::bounds()) }}" data-area="{{ $areaId }}"
     data-text-set="{{ __('Pin set. The technician will be guided here.') }}"
     data-text-none="{{ __('No pin yet. Move the map until the pin is on the house.') }}"
     data-text-finding="{{ __('Finding your location…') }}"
     data-text-denied="{{ __('Your location is off or not allowed. Move the map to your house instead.') }}"
     data-text-outside="{{ __('That place is outside the Philippines. Move the map to the house.') }}"
     data-text-failed="{{ __('The map could not load. You can skip it: the address is enough.') }}"
     data-text-paste-bad="{{ __('No location found in that text. Paste coordinates such as 7.44781, 125.80772.') }}"
     data-text-change="{{ __('Change the pin') }}" data-text-open="{{ __('Open the map') }}" data-text-close="{{ __('Hide the map') }}">
    @if ($titled)
        <p class="label mb-1">{{ $staff ? __('Map pin') : __('Pin your house on the map') }} <span class="font-normal text-slate-600">{{ __('(optional)') }}</span></p>
    @endif
    <p class="text-sm text-slate-600">{{ $hint }}</p>

    <input type="hidden" name="pin_lat" value="{{ $pin ? number_format($pin->latitude, 6, '.', '') : '' }}" data-pin-lat>
    <input type="hidden" name="pin_lng" value="{{ $pin ? number_format($pin->longitude, 6, '.', '') : '' }}" data-pin-lng>

    <p class="mt-2 flex items-center gap-2 font-medium text-emerald-800" data-pin-summary @unless ($pin) hidden @endunless>
        <x-icon name="check" class="h-5 w-5" /> {{ __('Pin set') }}
    </p>

    <button type="button" class="btn btn-secondary mt-2 w-full" aria-expanded="false" aria-controls="pin-panel" data-pin-open>
        <x-icon name="map" /> <span data-pin-open-label>{{ $pin ? __('Change the pin') : __('Open the map') }}</span>
    </button>

    <div id="pin-panel" class="mt-3 space-y-2" data-pin-panel hidden>
        <p class="text-sm text-slate-600">{{ __('Move the map until the pin is on the house. Pinch or use + and − to zoom.') }}</p>

        <div class="pin-frame">
            <div class="pin-map" data-pin-map role="region" aria-label="{{ __('Map. Drag it, or use the arrow keys, to put the pin on the house.') }}"></div>
            <svg class="pin-marker" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path fill="currentColor" stroke="#fff" stroke-width="1.5" d="M12 22.5s-7.5-6.6-7.5-12a7.5 7.5 0 0115 0c0 5.4-7.5 12-7.5 12z"/>
                <circle cx="12" cy="10.5" r="2.75" fill="#fff"/>
            </svg>
        </div>

        @if ($staff)
            <div>
                <label for="pin-paste" class="sr-only">{{ __('Coordinates or Google Maps link') }}</label>
                <input type="text" id="pin-paste" class="input" inputmode="decimal" autocomplete="off" maxlength="2048"
                       placeholder="{{ __('Paste coordinates or a Google Maps link') }}" data-pin-paste>
            </div>
        @endif

        {{-- Staff type bookings in at the shop, where "my location" would pin the shop. --}}
        <div @class(['grid gap-2', 'grid-cols-2' => ! $staff])>
            @unless ($staff)
                <button type="button" class="btn btn-secondary" data-pin-locate><x-icon name="locate" /> {{ __('Use my location') }}</button>
            @endunless
            <button type="button" class="btn btn-secondary" data-pin-clear><x-icon name="x" /> {{ __('Remove pin') }}</button>
        </div>

        <p class="text-sm font-medium text-slate-700" role="status" data-pin-status>{{ $pin ? __('Pin set. The technician will be guided here.') : __('No pin yet. Move the map until the pin is on the house.') }}</p>
    </div>

    <x-field-error :name="$errors->has('pin_lat') ? 'pin_lat' : 'pin_lng'" />
</div>
