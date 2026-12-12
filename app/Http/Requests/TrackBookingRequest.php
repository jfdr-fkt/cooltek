<?php

namespace App\Http\Requests;

use App\Support\PhoneNumber;
use App\Support\ReferenceCode;
use Illuminate\Foundation\Http\FormRequest;

/** Track a booking: needs BOTH the reference code and the mobile number used. */
class TrackBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reference_code' => ReferenceCode::normalize($this->input('reference_code')),
            'contact_number' => PhoneNumber::normalize($this->input('contact_number')),
        ]);
    }

    public function rules(): array
    {
        return [
            'reference_code' => ['required', 'string', 'regex:/^CT-[2-9A-Z]{6}$/'],
            'contact_number' => ['required', 'string', 'regex:'.PhoneNumber::PATTERN],
        ];
    }

    public function messages(): array
    {
        return [
            'reference_code.regex' => __('Reference codes look like CT-4F9K2Q.'),
            'contact_number.regex' => __('Enter the 11-digit mobile number you used, for example 0917 123 4567.'),
        ];
    }
}
