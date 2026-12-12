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
}
