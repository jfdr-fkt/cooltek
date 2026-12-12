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
            self::Access => __('Get a copy of my data'),
            self::Correction => __('Correct my data'),
            self::Deletion => __('Delete my data'),
        };
    }
}
