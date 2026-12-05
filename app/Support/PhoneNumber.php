<?php

namespace App\Support;

use RuntimeException;

/**
 * Philippine mobile numbers.
 *
 * Accepts "0917 123 4567", "0917-123-4567", "+639171234567" or "639171234567"
 * and stores the canonical form 09XXXXXXXXX.
 */
final class PhoneNumber
{
    public const PATTERN = '/^09\d{9}$/';

    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if (str_starts_with($digits, '639') && strlen($digits) === 12) {
            $digits = '0'.substr($digits, 2);
        } elseif (str_starts_with($digits, '9') && strlen($digits) === 10) {
            $digits = '0'.$digits;
        }

        return $digits === '' ? null : $digits;
    }

    public static function isValid(?string $normalized): bool
    {
        return $normalized !== null && preg_match(self::PATTERN, $normalized) === 1;
    }

    /**
     * Keyed hash used as a searchable "blind index" for encrypted phone numbers.
     */
    public static function hash(string $normalized): string
    {
        $key = config('cooltek.security.blind_index_key');

        if (! is_string($key) || strlen($key) < 32) {
            throw new RuntimeException('BLIND_INDEX_KEY is missing or too short. Run: php artisan cooltek:key');
        }

        return hash_hmac('sha256', $normalized, $key);
    }

    /** 0917 123 4567 -> 0917 ••• 4567 */
    public static function mask(?string $normalized): string
    {
        if (! self::isValid($normalized)) {
            return '—';
        }

        return substr($normalized, 0, 4).' ••• '.substr($normalized, -4);
    }

    /** 09171234567 -> 0917 123 4567 */
    public static function format(?string $normalized): string
    {
        if (! self::isValid($normalized)) {
            return (string) $normalized;
        }

        return substr($normalized, 0, 4).' '.substr($normalized, 4, 3).' '.substr($normalized, 7);
    }
}
