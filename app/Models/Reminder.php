<?php

namespace App\Models;

use App\Enums\AlarmResponse;
use App\Enums\ReminderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table 8.9 reminders: one job alarm sent to one staff member, and the answer to it. */
class Reminder extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'reminder_id';

    protected $fillable = ['booking_id', 'user_id', 'job_starts_at', 'remind_at', 'status', 'response', 'responded_at'];

    protected function casts(): array
    {
        return [
            'job_starts_at' => 'immutable_datetime',
            'remind_at' => 'datetime',
            'responded_at' => 'datetime',
            'status' => ReminderStatus::class,
            'response' => AlarmResponse::class,
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
