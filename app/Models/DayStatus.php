<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\DayLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table 8.6 day_status: a day the Administrator marked Available or Not available. */
class DayStatus extends Model
{
    public $timestamps = false;

    protected $table = 'day_status';

    protected $primaryKey = 'day_status_id';

    protected $fillable = ['service_type_id', 'set_by', 'status_date', 'status', 'note'];

    protected function casts(): array
    {
        return [
            'status_date' => DateOnly::class,
            'status' => DayLevel::class,
        ];
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class, 'service_type_id');
    }

    public function setBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by');
    }
}
