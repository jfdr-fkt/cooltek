<?php

namespace App\Http\Requests;

use App\Models\ServiceArea;
use App\Models\ServiceType;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Public booking request (screen S1). Only the data needed to do the job is
 * collected: service, town, day, number of houses/units, name, mobile number,
 * address and an optional description of the problem (data minimization, RA 10173).
 */
class StoreBookingRequest extends FormRequest
{
    public const NAME_PATTERN = "/^[\pL\pM][\pL\pM .,'\-ñÑ]*$/u";

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'contact_number' => PhoneNumber::normalize($this->input('contact_number')),
            'full_name' => preg_replace('/\s+/u', ' ', trim((string) $this->input('full_name'))),
        ]);
    }

    public function rules(): array
    {
        return [
            'service_type_id' => ['required', 'integer', Rule::exists('service_types', 'service_type_id')->where('status', 'active')],
            'area_id' => ['required', 'integer', Rule::exists('service_areas', 'area_id')->where('status', 'active')],
            'preferred_date' => ['required', 'date_format:Y-m-d', ...$this->dateWindow()],
            'units_count' => ['required', 'integer', 'min:1', 'max:'.config('cooltek.booking.max_units')],
            'full_name' => ['required', 'string', 'min:2', 'max:100', 'regex:'.self::NAME_PATTERN],
            'contact_number' => ['required', 'string', 'regex:'.PhoneNumber::PATTERN],
            'service_address' => ['required', 'string', 'min:5', 'max:255'],
            'problem_description' => ['nullable', 'string', 'max:1000'],
            'consent' => ['accepted'],
        ];
    }

    /** Customers pick from tomorrow up to the end of the day strip. */
    protected function dateWindow(): array
    {
        return [
            'after:today',
            'before_or_equal:'.now()->addDays((int) config('cooltek.booking.days_ahead'))->format('Y-m-d'),
        ];
    }

    /** Coverage rule: servicing only in covered towns; installation from any location. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['service_type_id', 'area_id'])) {
                    return;
                }

                $service = ServiceType::find($this->integer('service_type_id'));
                $area = ServiceArea::find($this->integer('area_id'));

                if ($service && $area && ! $service->isInstallation() && ! $area->servicing_covered) {
                    $towns = ServiceArea::active()->where('servicing_covered', true)->orderBy('area_name')->pluck('area_name')->join(', ', ' and ');
                    $validator->errors()->add('area_id', "Cleaning and repair are only offered in {$towns}. Installation is accepted from any location.");
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'contact_number.regex' => 'Enter an 11-digit Philippine mobile number, for example 0917 123 4567.',
            'full_name.regex' => 'Use letters only for your name.',
            'preferred_date.after' => 'Please pick a day from tomorrow onward.',
            'preferred_date.before_or_equal' => 'Please pick a day within the next '.config('cooltek.booking.days_ahead').' days.',
            'consent.accepted' => 'Please confirm that you are 18 or older and agree to the Terms and Privacy Policy.',
        ];
    }

    public function attributes(): array
    {
        return [
            'service_type_id' => 'service',
            'area_id' => 'town or area',
            'preferred_date' => 'day',
            'units_count' => 'number of houses or units',
            'full_name' => 'name',
            'contact_number' => 'mobile number',
            'service_address' => 'address',
            'problem_description' => 'problem description',
        ];
    }

    /** Only these fields reach the service layer. */
    public function bookingData(): array
    {
        return $this->safe()->only([
            'service_type_id', 'area_id', 'preferred_date', 'units_count',
            'full_name', 'contact_number', 'service_address', 'problem_description',
        ]);
    }
}
