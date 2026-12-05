<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\WarrantyStatus;
use App\Enums\WarrantyType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table 8.12 warranties */
class Warranty extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'warranty_id';

    protected $fillable = ['unit_id', 'booking_id', 'warranty_type', 'start_date', 'end_date', 'status', 'void_reason'];

    protected function casts(): array
    {
        return [
            'warranty_type' => WarrantyType::class,
            'status' => WarrantyStatus::class,
            'start_date' => DateOnly::class,
            'end_date' => DateOnly::class,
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

    /** Status as of today, even before the nightly refresh job runs. */
    public function currentStatus(): WarrantyStatus
    {
        if ($this->status === WarrantyStatus::Void) {
            return WarrantyStatus::Void;
        }

        return $this->end_date->lt(CarbonImmutable::today()) ? WarrantyStatus::Expired : WarrantyStatus::Active;
    }
}
