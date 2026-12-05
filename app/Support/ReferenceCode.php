<?php

namespace App\Support;

use Closure;
use RuntimeException;

/**
 * Random, unguessable reference codes such as CT-4F9K2Q.
 *
 * The alphabet leaves out 0/O and 1/I/L so codes are easy to read over the phone.
 * 6 characters from 31 symbols give about 887 million combinations; lookups are
 * also rate limited and need the matching mobile number.
 */
final class ReferenceCode
{
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const LENGTH = 6;

    /**
     * @param  Closure(string): bool  $exists  returns true when the code is already used
     */
    public static function generate(string $prefix, Closure $exists): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = $prefix.'-'.self::random();

            if (! $exists($code)) {
                return $code;
            }
        }

        throw new RuntimeException('Could not generate a unique reference code.');
    }

    public static function normalize(?string $input): string
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string) $input) ?? '');

        // Accept codes typed without the dash, e.g. "CT4F9K2Q".
        if (preg_match('/^([A-Z]{2})([2-9A-Z]{6})$/', $code, $m) === 1) {
            return $m[1].'-'.$m[2];
        }

        return $code;
    }

    private static function random(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $out = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $out .= self::ALPHABET[random_int(0, $max)];
        }

        return $out;
    }
}
