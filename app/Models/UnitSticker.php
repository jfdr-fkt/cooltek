<?php

namespace App\Models;

use App\Support\ReferenceCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A QR code for one aircon unit: a sticker from a printed sheet, or a code with no sheet that the
 * customer's status page shows. Scanning it opens the unit's page (services and warranty, never a
 * name, number or address) with buttons to book that aircon again.
 *
 * The secret code in the link is 24 random letters and digits (about 143 bits), so codes cannot be
 * guessed or counted through. It is encrypted at rest and looked up by its SHA-256 hash, the way
 * API tokens are kept. short_code ("AC-4F9K2Q") is printed under the QR for staff to type.
 */
class UnitSticker extends Model
{
    public const UPDATED_AT = null;

    public const CODE_LENGTH = 24;

    protected $primaryKey = 'sticker_id';

    protected $hidden = ['code', 'code_hash'];

    protected function casts(): array
    {
        return [
            'code' => 'encrypted',
            'created_at' => 'datetime',
            'linked_at' => 'datetime',
            'retired_at' => 'datetime',
        ];
    }

    /** A new code; on $unit when given, else free to print and stick on later. */
    public static function issue(?AcUnit $unit = null, ?int $batchNo = null): self
    {
        $code = Str::random(self::CODE_LENGTH);

        $sticker = new self;
        $sticker->code = $code;
        $sticker->code_hash = self::hashCode($code);
        $sticker->short_code = ReferenceCode::generate('AC', fn (string $short): bool => self::where('short_code', $short)->exists());
        $sticker->batch_no = $batchNo;
        $sticker->unit_id = $unit?->unit_id;
        $sticker->linked_at = $unit ? now() : null;
        $sticker->save();

        return $sticker;
    }

    /** The code from a scanned link, if it is still on. */
    public static function findActive(string $code): ?self
    {
        return self::query()->active()->where('code_hash', self::hashCode($code))->first();
    }

    /** Accepts the printed code as typed: "ac 4f9k2q", "AC4F9K2Q" or "AC-4F9K2Q". */
    public static function normalizeShortCode(?string $input): string
    {
        return ReferenceCode::normalize($input);
    }

    public static function hashCode(string $code): string
    {
        return hash('sha256', $code);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('retired_at');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(AcUnit::class, 'unit_id');
    }

    public function isActive(): bool
    {
        return $this->retired_at === null;
    }

    /** What scanning opens. Uses the site's own address (APP_URL), like the flyer code, so prints stay valid. */
    public function url(): string
    {
        return rtrim((string) config('app.url'), '/').route('stickers.show', $this->code, absolute: false);
    }
}
