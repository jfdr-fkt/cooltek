<?php

namespace App\Models;

use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Once;

/**
 * A shop-wide setting changed on the Settings page (table settings: key and value). Read through
 * the classes that know what each one means, such as App\Support\BookingWindow.
 */
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory;

    public const CREATED_AT = null;

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value', 'updated_by'];

    /** A saved value, or null when the setting was never changed. Every setting is read once per request. */
    public static function valueOf(string $key): ?string
    {
        $values = once(fn (): array => static::query()->pluck('value', 'key')->all());

        return $values[$key] ?? null;
    }

    public static function put(string $key, ?string $value, User $by): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $by->user_id]);

        // The next read sees the new value, even in this same request.
        Once::flush();
    }
}
