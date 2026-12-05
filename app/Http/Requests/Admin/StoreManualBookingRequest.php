<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\StoreBookingRequest;
use Illuminate\Validation\Rule;

/**
 * A booking that the Administrator types in from a phone call or a Messenger chat.
 * Same rules as the public form, except: the source is required, today is allowed,
 * and the customer's consent was given on the call.
 */
class StoreManualBookingRequest extends StoreBookingRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['consent']);

        return $rules + [
            'source' => ['required', Rule::in(['call', 'messenger'])],
            'consent_verbal' => ['accepted'],
        ];
    }

    protected function dateWindow(): array
    {
        return ['after_or_equal:today', 'before_or_equal:'.now()->addDays(90)->format('Y-m-d')];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'consent_verbal.accepted' => 'Confirm that the customer agreed to give these details for the booking.',
            'preferred_date.after_or_equal' => 'The day cannot be in the past.',
        ];
    }
}
