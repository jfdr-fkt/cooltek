<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Casts\TimeOnly;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use Carbon\CarbonImmutable;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Table 8.8 bookings.
 *
 * status, confirmed_by and reference_code are deliberately NOT fillable: they
 * are only changed by BookingService, so a tampered form cannot set them.
 *
 * @property BookingStatus $status
 * @property CarbonImmutable $preferred_date
 * @property CarbonImmutable|null $scheduled_date
 */
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $primaryKey = 'booking_id';

    protected $fillable = [
        'customer_id',
        'service_type_id',
        'area_id',
        'unit_id',
        'source',
        'service_address',
        'preferred_date',
        'scheduled_date',
        'scheduled_time',
        'units_count',
        'problem_description',
        'admin_note',
    ];

    protected $hidden = ['service_address'];

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'source' => BookingSource::class,
            'service_address' => 'encrypted',
            'preferred_date' => DateOnly::class,
            'scheduled_date' => DateOnly::class,
            'scheduled_time' => TimeOnly::class,
            'units_count' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class, 'service_type_id');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class, 'area_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(AcUnit::class, 'unit_id');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function technicians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'job_assignments', 'booking_id', 'technician_id')
            ->withPivot('assigned_at');
    }

    public function report(): HasOne
    {
        return $this->hasOne(JobReport::class, 'booking_id');
    }

    public function warranties(): HasMany
    {
        return $this->hasMany(Warranty::class, 'booking_id');
    }

    public function scopeStatus(Builder $query, BookingStatus ...$statuses): Builder
    {
        return $query->whereIn('status', $statuses);
    }

    public function scopeOnDate(Builder $query, CarbonImmutable|string $date): Builder
    {
        $day = $date instanceof CarbonImmutable ? $date->toDateString() : $date;

        return $query->where('scheduled_date', $day);
    }

    /** Ordered the way the team works through a day: by time, unscheduled last. */
    public function scopeAgendaOrder(Builder $query): Builder
    {
        return $query->orderByRaw('scheduled_time is null')->orderBy('scheduled_time')->orderBy('booking_id');
    }

    public function isAssignedTo(User $user): bool
    {
        return $this->technicians()->whereKey($user->getKey())->exists();
    }

    /** The day the job will happen (scheduled if set, otherwise the day asked for). */
    public function effectiveDate(): CarbonImmutable
    {
        return $this->scheduled_date ?? $this->preferred_date;
    }

    public function timeLabel(): string
    {
        if (! $this->scheduled_time) {
            return 'Time not set';
        }

        return CarbonImmutable::createFromFormat('H:i', $this->scheduled_time)->format('g:i A');
    }
}
