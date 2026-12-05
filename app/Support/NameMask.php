<?php

namespace App\Support;

/**
 * Shows only the first letter of each part of a name: "Maria Lopez" -> "M••• L•••".
 * Used on public pages so that a lookup never reveals a full name.
 */
final class NameMask
{
    public static function mask(?string $name): string
    {
        $parts = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($parts === []) {
            return '•••';
        }

        return implode(' ', array_map(
            fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)).'•••',
            $parts,
        ));
    }
}
