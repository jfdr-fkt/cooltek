<?php

namespace App\Models;

use App\Enums\GuideUnit;
use App\Enums\MediaPlacement;
use App\Enums\RecordStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Table 8.4 service_types */
class ServiceType extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'service_type_id';

    protected $fillable = ['type_name', 'description', 'daily_guide', 'guide_unit', 'status'];

    protected function casts(): array
    {
        return [
            'daily_guide' => 'integer',
            'guide_unit' => GuideUnit::class,
            'status' => RecordStatus::class,
        ];
    }

    /** The photo shown for this service on the home page (at most one). */
    public function photo(): HasOne
    {
        return $this->hasOne(MediaItem::class, 'service_type_id')
            ->where('placement', MediaPlacement::Service)
            ->where('is_visible', true);
    }

    /** Name of the bundled placeholder picture used until a real photo is uploaded. */
    public function placeholder(): string
    {
        return match ($this->icon()) {
            'sparkles' => 'cleaning',
            'wrench' => 'repair',
            default => 'installation',
        };
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', RecordStatus::Active);
    }

    /** Cleaning and repair are "servicing"; only servicing is limited to the coverage list. */
    public function isInstallation(): bool
    {
        return str_contains(strtolower($this->type_name), 'install');
    }

    /** Name of the <x-icon> shown on service tiles and job cards. */
    public function icon(): string
    {
        $name = strtolower($this->type_name);

        return match (true) {
            str_contains($name, 'install') => 'aircon',
            str_contains($name, 'clean') => 'sparkles',
            str_contains($name, 'repair'), str_contains($name, 'trouble') => 'wrench',
            default => 'aircon',
        };
    }

    public function guideText(): string
    {
        if ($this->daily_guide === null) {
            return 'No fixed number';
        }

        return 'About '.$this->daily_guide.' '.$this->guide_unit->label($this->daily_guide).' a day';
    }
}
