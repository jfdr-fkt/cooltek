<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Confirm a request (S5) or move a scheduled job (S6): date, time, optional crew of technicians. */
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
            ...self::crewRules(required: false),
            'override' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return self::crewMessages();
    }

    public function attributes(): array
    {
        return ['scheduled_date' => __('date'), 'scheduled_time' => __('time'), 'technician_ids' => __('technicians'), 'technician_ids.*' => __('technician')];
    }

    /** @return list<int> */
    public function technicianIds(): array
    {
        return array_map('intval', $this->validated('technician_ids') ?? []);
    }

    /**
     * The crew sent on one job (technician_ids[]): active technicians or administrators.
     * Checked against one list in memory, so a long tampered list runs no extra queries.
     *
     * @return array<string, list<mixed>>
     */
    public static function crewRules(bool $required): array
    {
        $assignable = User::active()->whereIn('role', [UserRole::Technician, UserRole::Admin])->pluck('user_id')->all();

        return [
            'technician_ids' => [$required ? 'required' : 'nullable', 'array', 'max:10'],
            'technician_ids.*' => ['bail', 'integer', 'distinct', Rule::in($assignable)],
        ];
    }

    /** @return array<string, string> */
    public static function crewMessages(): array
    {
        return [
            'technician_ids.required' => __('Pick at least one technician.'),
            'technician_ids.max' => __('Send at most 10 people on one job.'),
            'technician_ids.*.in' => __('That staff member is not active and cannot be assigned.'),
            'technician_ids.*.distinct' => __('A technician was picked twice.'),
        ];
    }
}
