<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table 8.11 reminders (job alarms). Used by the alarm feature in the next phase. */
class Reminder extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'reminder_id';

    protected $fillable = ['booking_id', 'user_id', 'remind_at', 'status', 'response', 'responded_at'];

    protected function casts(): array
    {
        return [
            'remind_at' => 'datetime',
            'responded_at' => 'datetime',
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
