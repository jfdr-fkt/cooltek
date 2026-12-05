<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table 8.14 followups (follow-up call list; built in the next phase). */
class Followup extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'followup_id';

    protected $fillable = ['unit_id', 'booking_id', 'handled_by', 'reason', 'due_date', 'status', 'handled_at'];

    protected function casts(): array
    {
        return [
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
}
