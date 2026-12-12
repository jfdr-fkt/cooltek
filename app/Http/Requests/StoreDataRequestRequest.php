<?php

namespace App\Http\Requests;

use App\Enums\DataRequestType;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Privacy request form: access, correction or deletion of personal data (RA 10173). */
class StoreDataRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['contact_number' => PhoneNumber::normalize($this->input('contact_number'))]);
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'min:2', 'max:100', 'regex:'.StoreBookingRequest::NAME_PATTERN],
            'contact_number' => ['required', 'string', 'regex:'.PhoneNumber::PATTERN],
            'request_type' => ['required', Rule::enum(DataRequestType::class)],
            'details' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'contact_number.regex' => __('Enter the 11-digit mobile number you used with the shop.'),
            'full_name.regex' => __('Use letters only for your name.'),
        ];
    }
}
