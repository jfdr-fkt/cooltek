<?php

namespace App\Http\Requests;

use App\Enums\AlarmResponse;
use App\Http\Requests\Admin\ConfirmBookingRequest;
use App\Models\Reminder;
use App\Services\AlarmService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The answer to a job alarm (S8): On it, Delay (a later time today and a note for the customer),
 * or Send a technician (administrators only: they pick the crew).
 */
class AnswerAlarmRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Reminder $reminder */
        $reminder = $this->route('reminder');
        $user = $this->user();

        if ($user === null || ! app(AlarmService::class)->canAnswer($user, $reminder->booking)) {
            return false;
        }

        // Sending someone else is the administrator's call.
        return $this->input('response') !== AlarmResponse::SendTech->value || $user->isAdmin();
    }

    public function rules(): array
    {
        $response = $this->input('response');

        return [
            'response' => ['required', Rule::enum(AlarmResponse::class)],
            'time' => [$response === AlarmResponse::Delay->value ? 'required' : 'nullable', 'date_format:H:i'],
            'note' => [$response === AlarmResponse::Delay->value ? 'required' : 'nullable', 'string', 'max:150'],
            ...($response === AlarmResponse::SendTech->value ? ConfirmBookingRequest::crewRules(required: true) : []),
        ];
    }

    public function messages(): array
    {
        return [
            'time.required' => __('Pick the new time.'),
            'note.required' => __('Write why, so the customer can be told.'),
            ...ConfirmBookingRequest::crewMessages(),
        ];
    }

    public function response(): AlarmResponse
    {
        return AlarmResponse::from($this->validated('response'));
    }

    /** @return array{time?: string, note?: string, technician_ids?: list<int>} */
    public function details(): array
    {
        return array_filter([
            'time' => $this->validated('time'),
            'note' => $this->validated('note'),
            'technician_ids' => array_map('intval', $this->validated('technician_ids') ?? []),
        ], fn ($value) => $value !== null && $value !== []);
    }
}
