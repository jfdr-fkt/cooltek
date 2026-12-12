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
        return match ($this->kind()) {
            'cleaning', 'repair' => $this->kind(),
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
        return $this->kind() === 'installation';
    }

    /**
     * What kind of work this is, read from its name (the shop may rename a service in Settings).
     *
     * @return 'installation'|'cleaning'|'repair'|'other'
     */
    public function kind(): string
    {
        $name = strtolower($this->type_name);

        return match (true) {
            str_contains($name, 'install') => 'installation',
            str_contains($name, 'clean') => 'cleaning',
            str_contains($name, 'repair'), str_contains($name, 'trouble') => 'repair',
            default => 'other',
        };
    }

    /** Name of the <x-icon> shown on service tiles and job cards. */
    public function icon(): string
    {
        return match ($this->kind()) {
            'cleaning' => 'sparkles',
            'repair' => 'wrench',
            default => 'aircon',
        };
    }

    public function guideText(): string
    {
        if ($this->daily_guide === null) {
            return __('No fixed number');
        }

        return match ($this->guide_unit) {
            GuideUnit::Jobs => trans_choice('About :count house a day|About :count houses a day', $this->daily_guide),
            GuideUnit::Units => trans_choice('About :count unit a day|About :count units a day', $this->daily_guide),
        };
    }
}
