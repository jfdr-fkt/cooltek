<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table 8.5 service_areas */
class ServiceArea extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'area_id';

    protected $fillable = ['area_name', 'locality', 'servicing_covered', 'status'];

    protected function casts(): array
    {
        return [
            'servicing_covered' => 'boolean',
            'status' => RecordStatus::class,
        ];
    }

    public function barangays(): HasMany
    {
        return $this->hasMany(Barangay::class, 'area_id')->orderBy('barangay_name');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', RecordStatus::Active);
    }
}
