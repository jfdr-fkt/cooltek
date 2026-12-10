<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\FollowupReason;
use App\Enums\FollowupStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table 8.13 followups: one customer to call (cleaning due, warranty ending, waiting-list day with room). */
class Followup extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'followup_id';

    protected $fillable = ['unit_id', 'booking_id', 'handled_by', 'reason', 'due_date', 'status', 'handled_at'];

    protected function casts(): array
    {
        return [
            'reason' => FollowupReason::class,
            'status' => FollowupStatus::class,
            'due_date' => DateOnly::class,
            'handled_at' => 'datetime',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(AcUnit::class, 'unit_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /** The person to call: the unit's owner, or the customer waiting for a day. */
    public function customer(): ?Customer
    {
        return $this->unit?->customer ?? $this->booking?->customer;
    }
}
