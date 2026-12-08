<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table 8.7 ac_units */
class AcUnit extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'unit_id';

    protected $fillable = [
        'customer_id',
        'brand',
        'model',
        'bought_at_citi',
        'citi_receipt_no',
        'purchase_date',
        'installed_by_shop',
        'install_date',
    ];

    protected function casts(): array
    {
        return [
            'bought_at_citi' => 'boolean',
            'installed_by_shop' => 'boolean',
            'purchase_date' => DateOnly::class,
            'install_date' => DateOnly::class,
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function warranties(): HasMany
    {
        return $this->hasMany(Warranty::class, 'unit_id');
    }

    /** QR codes on this unit (printed stickers, and the code on the customer's status page). */
    public function stickers(): HasMany
    {
        return $this->hasMany(UnitSticker::class, 'unit_id');
    }

    /** The codes that still work, oldest first. */
    public function activeStickers(): HasMany
    {
        return $this->stickers()->whereNull('retired_at')->orderBy('sticker_id');
    }

    /** Visits that recorded this unit. */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'unit_id');
    }

    public function label(): string
    {
        return trim($this->brand.' '.$this->model);
    }
}
