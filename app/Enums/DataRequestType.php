<?php

namespace App\Enums;

/** Data subject rights under the Data Privacy Act of 2012 (RA 10173). */
enum DataRequestType: string
{
    case Access = 'access';
    case Correction = 'correction';
    case Deletion = 'deletion';

    public function label(): string
    {
        return match ($this) {
            self::Access => 'Get a copy of my data',
            self::Correction => 'Correct my data',
            self::Deletion => 'Delete my data',
        };
    }
}
