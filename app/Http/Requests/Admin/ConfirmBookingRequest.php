<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Confirm a request (S5) or move a scheduled job (S6): date, time, optional technician. */
class ConfirmBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'scheduled_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.now()->addDays(180)->format('Y-m-d')],
            'scheduled_time' => ['required', 'date_format:H:i'],
            'technician_id' => ['nullable', 'integer', Rule::exists('users', 'user_id')->where('status', 'active')],
            'override' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['scheduled_date' => 'date', 'scheduled_time' => 'time', 'technician_id' => 'technician'];
    }
}
