<?php

namespace App\Support;

/**
 * One-time passwords for new staff accounts and password resets.
 * 12 characters, letters and digits, without look-alike characters (0/O, 1/l/I).
 */
class TemporaryPassword
{
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const LENGTH = 12;

    public static function generate(): string
    {
        $max = strlen(self::ALPHABET) - 1;

        do {
            $password = '';

            for ($i = 0; $i < self::LENGTH; $i++) {
                $password .= self::ALPHABET[random_int(0, $max)];
            }
        } while (! preg_match('/\d/', $password) || ! preg_match('/[a-zA-Z]/', $password));

        return $password;
    }
}
