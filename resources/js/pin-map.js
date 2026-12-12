/*
 * The "pin my house" map (components/location-pin). Loaded by app.js only when "Open the map" is tapped,
 * so Leaflet (about 40 KB) and the map pictures cost nothing to people who skip it.
 *
 * The pin is the middle of the map: moving the map (finger, mouse or arrow keys) sets it, and zooming keeps
 * the middle where it is. "Use my location" jumps to the phone's position; staff can paste coordinates or a
 * Google Maps link from a Messenger chat. The pin goes into the hidden pin_lat / pin_lng fields.
 */
import { map as leafletMap, tileLayer } from 'leaflet/dist/leaflet-src.esm.js';
import 'leaflet/dist/leaflet.css';

const json = (text, fallback) => {
    try {
        return JSON.parse(text);
    } catch {
        return fallback;
    }
};

/** "7.44781, 125.80772", or a Google Maps link with "@7.44781,125.80772" or "q=7.44781,125.80772". */
export function readCoordinates(text) {
    const found = /@(-?\d{1,2}\.\d+),\s*(-?\d{1,3}\.\d+)/.exec(text) ?? /(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/.exec(text);
    return found ? [Number(found[1]), Number(found[2])] : null;
}

export function createPinMap(picker) {
    const t = picker.dataset;
    const [south, west, north, east] = json(t.bounds, [4.5, 116, 21.5, 127]);
    const inside = (lat, lng) => lat >= south && lat <= north && lng >= west && lng <= east;

    const lat = picker.querySelector('[data-pin-lat]');
    const lng = picker.querySelector('[data-pin-lng]');
    const status = picker.querySelector('[data-pin-status]');
    const summary = picker.querySelector('[data-pin-summary]');
    const say = (text) => (status.textContent = text);

    const setPin = (point) => {
        if (!inside(point.lat, point.lng)) {
            say(t.textOutside);
            return;
        }
        lat.value = point.lat.toFixed(6);
        lng.value = point.lng.toFixed(6);
        picker.dataset.pinned = '1';
        summary.hidden = false;
        say(t.textSet);
    };

    const clearPin = () => {
        lat.value = '';
        lng.value = '';
        picker.dataset.pinned = '0';
        summary.hidden = true;
        say(t.textNone);
    };

    // Open on the pin, else on the town picked in step 1 (the staff form's Town, or the booking's town on its
    // page), else on the shop's area.
    const towns = json(t.towns, {});
    const town = picker.closest('form')?.elements.namedItem('area_id')?.value || t.area;
    const pinned = lat.value !== '' && lng.value !== '';
    const center = pinned ? [Number(lat.value), Number(lng.value)] : (towns[town] ?? json(t.start, [7.4479, 125.8077]));

    const map = leafletMap(picker.querySelector('[data-pin-map]'), {
        center,
        zoom: pinned ? 18 : 14,
        minZoom: 6,
        maxZoom: 19,
        maxBounds: [
            [south - 1, west - 1],
            [north + 1, east + 1],
        ],
        // Zooming never moves the middle, so it never moves the pin.
        scrollWheelZoom: 'center',
        touchZoom: 'center',
        doubleClickZoom: 'center',
    });
    map.attributionControl.setPrefix(false);
    tileLayer(t.tiles, {
        maxZoom: 19,
        attribution: `<a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">${t.attribution}</a>`,
    }).addTo(map);

    // Added after the first view is drawn, so only a move by the person sets the pin.
    map.on('moveend', () => setPin(map.getCenter()));

    picker.querySelector('[data-pin-clear]')?.addEventListener('click', clearPin);

    const locate = picker.querySelector('[data-pin-locate]');
    if (locate && !(window.isSecureContext && 'geolocation' in navigator)) {
        locate.hidden = true;
    }
    locate?.addEventListener('click', () => {
        say(t.textFinding);
        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                if (!inside(coords.latitude, coords.longitude)) {
                    say(t.textOutside);
                    return;
                }
                map.setView([coords.latitude, coords.longitude], 18);
                setPin(map.getCenter());
            },
            () => say(t.textDenied),
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 },
        );
    });

    const paste = picker.querySelector('[data-pin-paste]');
    const usePasted = () => {
        if (paste.value.trim() === '') return;
        const point = readCoordinates(paste.value);
        if (!point || !inside(point[0], point[1])) {
            say(point ? t.textOutside : t.textPasteBad);
            return;
        }
        map.setView(point, 18);
        setPin(map.getCenter());
    };
    paste?.addEventListener('change', usePasted);
    // Enter would send the whole booking form; here it only moves the map.
    paste?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            usePasted();
        }
    });

    return map;
}
