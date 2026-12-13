<?php

namespace App\Models;

use App\Support\PhoneNumber;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table 8.3 customers. Customers have no accounts.
 *
 * contact_number and address are encrypted at rest. Setting contact_number also
 * sets contact_hash, the keyed hash used to find a customer by phone number.
 */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $primaryKey = 'customer_id';

    protected $fillable = ['area_id', 'full_name', 'contact_number', 'address'];

    protected $hidden = ['contact_number', 'contact_hash', 'address'];

    protected function casts(): array
    {
        return [
            'contact_number' => 'encrypted',
            'address' => 'encrypted',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Customer $customer) {
            if ($customer->isDirty('contact_number')) {
                $normalized = PhoneNumber::normalize($customer->contact_number);
                $customer->contact_number = $normalized;
                $customer->contact_hash = $normalized ? PhoneNumber::hash($normalized) : null;
            }
        });
    }

    public function scopeWherePhone(Builder $query, string $phone): Builder
    {
        $normalized = PhoneNumber::normalize($phone);

        return $query->where('contact_hash', $normalized ? PhoneNumber::hash($normalized) : '');
    }

    public static function findByPhone(string $phone): ?self
    {
        return static::query()->wherePhone($phone)->first();
    }

    /** The name left on a record whose personal data was removed (PrivacyService). */
    public static function removedName(int $customerId): string
    {
        return 'Removed customer #'.$customerId;
    }

    /** Personal data removed on request: the record stays only so the job counts and reports stay right. */
    public function isRemoved(): bool
    {
        return $this->full_name === self::removedName($this->customer_id);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class, 'area_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'customer_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(AcUnit::class, 'customer_id');
    }
}
