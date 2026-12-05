<?php

namespace App\Enums;

/**
 * What the daily guide of a service counts.
 * Cleaning: about 5 houses (jobs) a day. Installation: about 5 units a day.
 */
enum GuideUnit: string
{
    case Jobs = 'jobs';
    case Units = 'units';

    public function label(int $count = 2): string
    {
        return match ($this) {
            self::Jobs => $count === 1 ? 'house' : 'houses',
            self::Units => $count === 1 ? 'unit' : 'units',
        };
    }
}
