<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table 8.13 warranty_claims */
class WarrantyClaim extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'claim_id';

    protected $fillable = ['warranty_id', 'claim_booking_id', 'decided_by', 'claim_reason', 'result', 'remarks', 'filed_at'];

    protected function casts(): array
    {
        return [
            'filed_at' => 'datetime',
        ];
    }

    public function warranty(): BelongsTo
    {
        return $this->belongsTo(Warranty::class, 'warranty_id');
    }
}
