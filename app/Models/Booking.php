<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Casts\TimeOnly;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Services\AlarmService;
use App\Support\MapPin;
use Carbon\CarbonImmutable;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * Table 8.8 bookings.
 *
 * status, confirmed_by and reference_code are deliberately NOT fillable: they
 * are only changed by BookingService, so a tampered form cannot set them.
 *
 * The services of a booking are in booking_services (services()); service_type_id
 * and units_count keep the first service and the total units for lists and sorting.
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
        'barangay_id',
        'unit_id',
        'source',
        'service_address',
        'location_pin',
        'preferred_date',
        'scheduled_date',
        'scheduled_time',
        'units_count',
        'problem_description',
        'admin_note',
    ];

    protected $hidden = ['service_address', 'location_pin'];

    /** The crew's Live Update follows the job: started, done, moved or cancelled (AlarmService::updateLive). */
    protected static function booted(): void
    {
        static::updated(function (Booking $booking): void {
            if ($booking->wasChanged(['status', 'scheduled_date', 'scheduled_time'])) {
                DB::afterCommit(fn () => app(AlarmService::class)->updateLive($booking));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'source' => BookingSource::class,
            'service_address' => 'encrypted',
            'location_pin' => 'encrypted',
            'preferred_date' => DateOnly::class,
            'scheduled_date' => DateOnly::class,
            'scheduled_time' => TimeOnly::class,
            'units_count' => 'integer',
            'created_at' => 'immutable_datetime',
            'admins_notified_at' => 'immutable_datetime',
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

    /** Every service of the visit, each with its own number of units (pivot units_count). */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(ServiceType::class, 'booking_services', 'booking_id', 'service_type_id')
            ->withPivot('units_count')
            ->orderBy('service_types.service_type_id');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class, 'area_id');
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class, 'barangay_id');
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

    /** "Cleaning · 3 units", or "Cleaning 3 units + Repair 1 unit" when the visit has several services. */
    public function servicesLabel(): string
    {
        if ($this->services->count() === 1) {
            $service = $this->services->first();

            return $service->type_name.' · '.self::unitsText($service->pivot->units_count);
        }

        return $this->services
            ->map(fn (ServiceType $service): string => $service->type_name.' '.self::unitsText($service->pivot->units_count))
            ->join(' + ');
    }

    public static function unitsText(int $units): string
    {
        return trans_choice(':count unit|:count units', $units);
    }

    public function includesInstallation(): bool
    {
        return $this->services->contains(fn (ServiceType $service): bool => $service->isInstallation());
    }

    /** Only installation (no cleaning or repair of units already there). */
    public function isInstallationOnly(): bool
    {
        return $this->services->isNotEmpty() && $this->services->every(fn (ServiceType $service): bool => $service->isInstallation());
    }

    /**
     * The address as typed (house, street, purok), then the barangay and town picked from the lists.
     * A town added later in Settings has no locality yet, so its name is used; "Other location" adds
     * nothing, as its address is typed in full.
     */
    public function fullAddress(): string
    {
        $town = $this->area?->locality ?? ($this->area?->servicing_covered ? $this->area->area_name : null);

        return collect([$this->service_address, $this->barangay?->barangay_name, $town])
            ->filter(fn (?string $part): bool => filled($part))
            ->join(', ');
    }

    /** Search text for Google Maps. */
    public function mapsQuery(): string
    {
        return $this->fullAddress().', Philippines';
    }

    /** The exact place pinned on the map, if the customer (or staff) set one. */
    public function pin(): ?MapPin
    {
        return MapPin::fromStored($this->location_pin);
    }

    /** Google Maps at the pin, or else a search for the address. */
    public function mapUrl(): string
    {
        return $this->pin()?->mapUrl() ?? 'https://www.google.com/maps/search/?api=1&query='.urlencode($this->mapsQuery());
    }

    /** Directions to the pin, or else to the place Google Maps finds for the address. */
    public function directionsUrl(): string
    {
        return $this->pin()?->directionsUrl() ?? $this->mapUrl();
    }

    public function timeLabel(): string
    {
        if (! $this->scheduled_time) {
            return __('Time not set');
        }

        return CarbonImmutable::createFromFormat('H:i', $this->scheduled_time)->format('g:i A');
    }

    /** The scheduled day and time together (shop time), or null while either is missing. */
    public function startsAt(): ?CarbonImmutable
    {
        if (! $this->scheduled_date || ! $this->scheduled_time) {
            return null;
        }

        return $this->scheduled_date->setTimeFromTimeString($this->scheduled_time);
    }

    /** Job alarms sent for this booking (and the answers). */
    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class, 'booking_id');
    }
}
