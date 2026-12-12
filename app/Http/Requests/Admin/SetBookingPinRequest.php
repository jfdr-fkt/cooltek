<?php

namespace App\Http\Requests\Admin;

use App\Support\MapPin;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Staff set, move or remove the map pin of a booking, for example from a location the customer
 * sent on Messenger after booking online. Empty fields remove the pin.
 */
class SetBookingPinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return MapPin::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return MapPin::messages();
    }

    public function pin(): ?MapPin
    {
        return MapPin::fromInput($this->validated('pin_lat'), $this->validated('pin_lng'));
    }
}
