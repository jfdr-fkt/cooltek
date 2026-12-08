<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A barangay of a serviced town, from the official list (PSGC), so the address a customer
 * gives is always inside the town they picked.
 */
class Barangay extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'barangay_id';

    protected $fillable = ['area_id', 'barangay_name'];

    public function area(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class, 'area_id');
    }
}
