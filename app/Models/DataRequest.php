<?php

namespace App\Models;

use App\Enums\DataRequestStatus;
use App\Enums\DataRequestType;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Data subject request under RA 10173 (access, correction, deletion). */
class DataRequest extends Model
{
    public const UPDATED_AT = null;

    protected $primaryKey = 'request_id';

    protected $fillable = ['full_name', 'contact_number', 'request_type', 'details'];

    protected $hidden = ['contact_number', 'contact_hash', 'details'];

    protected function casts(): array
    {
        return [
            'contact_number' => 'encrypted',
            'details' => 'encrypted',
            'request_type' => DataRequestType::class,
            'status' => DataRequestStatus::class,
            'handled_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (DataRequest $request) {
            if ($request->isDirty('contact_number')) {
                $normalized = PhoneNumber::normalize($request->contact_number);
                $request->contact_number = $normalized;
                $request->contact_hash = PhoneNumber::hash((string) $normalized);
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
