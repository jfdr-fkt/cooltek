<?php

namespace App\Support;

use App\Models\ServiceArea;
use Illuminate\Support\Collection;

/**
 * The optional map pin of a booking: the exact place of the house, set by the customer (or by staff
 * from a location sent on Messenger) by moving a map. Stored as "latitude,longitude" with 6 decimals
 * (about 10 cm), and only accepted inside the Philippines (config cooltek.map.bounds).
 */
final class MapPin
{
    public function __construct(
        public readonly float $latitude,
        public readonly float $longitude,
    ) {}

    /** The pin from the two form fields, or null when either is empty. Validation has checked the bounds. */
    public static function fromInput(mixed $latitude, mixed $longitude): ?self
    {
        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            return null;
        }

        return new self(round((float) $latitude, 6), round((float) $longitude, 6));
    }

    /** The pin as stored, or null for no pin (or text that is not one). */
    public static function fromStored(?string $stored): ?self
    {
        if ($stored === null || preg_match('/^(-?\d{1,2}\.\d{1,6}),(-?\d{1,3}\.\d{1,6})$/', $stored, $parts) !== 1) {
            return null;
        }

        return new self((float) $parts[1], (float) $parts[2]);
    }

    public function toStored(): string
    {
        return sprintf('%.6F,%.6F', $this->latitude, $this->longitude);
    }

    /** Opens the pin in Google Maps. */
    public function mapUrl(): string
    {
        return 'https://www.google.com/maps/search/?api=1&query='.$this->toStored();
    }

    /** Starts directions to the pin in Google Maps, from where the phone is. */
    public function directionsUrl(): string
    {
        return 'https://www.google.com/maps/dir/?api=1&destination='.$this->toStored();
    }

    /** @return array{0: float, 1: float, 2: float, 3: float} south, west, north, east */
    public static function bounds(): array
    {
        return array_map('floatval', config('cooltek.map.bounds'));
    }

    /**
     * The form fields pin_lat and pin_lng: both or neither (no pin), inside the Philippines.
     *
     * @return array{pin_lat: list<string>, pin_lng: list<string>}
     */
    public static function rules(): array
    {
        [$south, $west, $north, $east] = self::bounds();

        return [
            'pin_lat' => ['nullable', 'required_with:pin_lng', 'numeric', 'between:'.$south.','.$north],
            'pin_lng' => ['nullable', 'required_with:pin_lat', 'numeric', 'between:'.$west.','.$east],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        $outside = __('The map pin must be in the Philippines. Move the map or remove the pin.');
        $broken = __('The map pin did not come through. Set it again or remove it.');

        return [
            'pin_lat.between' => $outside,
            'pin_lng.between' => $outside,
            'pin_lat.required_with' => $broken,
            'pin_lng.required_with' => $broken,
            'pin_lat.numeric' => $broken,
            'pin_lng.numeric' => $broken,
        ];
    }

    /**
     * Where the map opens for each town, keyed by area_id (towns without one open on the shop's area).
     *
     * @param  Collection<int, ServiceArea>  $areas
     * @return array<int, array{0: float, 1: float}>
     */
    public static function townStarts(Collection $areas): array
    {
        $towns = config('cooltek.map.towns');

        return $areas
            ->filter(fn (ServiceArea $area): bool => isset($towns[$area->area_name]))
            ->mapWithKeys(fn (ServiceArea $area): array => [$area->area_id => $towns[$area->area_name]])
            ->all();
    }
}
