<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\StoreBookingRequest;
use App\Models\Customer;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Correct a customer's details. The mobile number must stay unique: it is how a customer finds their
 * bookings and how a new booking is matched to them.
 */
class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $address = trim((string) $this->input('address'));

        $this->merge([
            'full_name' => preg_replace('/\s+/u', ' ', trim((string) $this->input('full_name'))),
            'contact_number' => PhoneNumber::normalize($this->input('contact_number')),
            'address' => $address === '' ? null : $address,
        ]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'min:2', 'max:100', 'regex:'.StoreBookingRequest::NAME_PATTERN],
            'contact_number' => ['required', 'string', 'regex:'.PhoneNumber::PATTERN],
            'address' => ['nullable', 'string', 'max:255'],
            'area_id' => ['required', 'integer', Rule::exists('service_areas', 'area_id')],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('contact_number')) {
                    return;
                }

                /** @var Customer $customer */
                $customer = $this->route('customer');

                if (Customer::query()->wherePhone($this->input('contact_number'))->whereKeyNot($customer->getKey())->exists()) {
                    $validator->errors()->add('contact_number', __('Another customer already has this mobile number.'));
                }
            },
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'full_name.regex' => __('Use letters only for the name.'),
            'contact_number.regex' => __('Enter an 11-digit mobile number (09XXXXXXXXX).'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['full_name' => __('name'), 'contact_number' => __('mobile number'), 'address' => __('address'), 'area_id' => __('town or area')];
    }
}
