<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The days a customer can ask for on the booking page: from tomorrow up to two weeks ahead.
 * Requests for tomorrow close at the cut-off (5 PM, shop time) so the team can plan the day;
 * after it, the first open day is the day after tomorrow.
 */
final class BookingWindow
{
    public static function firstDay(?CarbonImmutable $now = null): CarbonImmutable
    {
        $now ??= CarbonImmutable::now();

        return $now->startOfDay()->addDays(self::pastCutoff($now) ? 2 : 1);
    }

    public static function lastDay(?CarbonImmutable $now = null): CarbonImmutable
    {
        return ($now ?? CarbonImmutable::now())->startOfDay()->addDays((int) config('cooltek.booking.days_ahead'));
    }

    public static function pastCutoff(?CarbonImmutable $now = null): bool
    {
        return ($now ?? CarbonImmutable::now())->format('H:i') >= self::cutoffTime();
    }

    /** How far ahead, as people say it: "2 weeks", or "10 days". */
    public static function aheadLabel(): string
    {
        $days = (int) config('cooltek.booking.days_ahead');

        return $days % 7 === 0 ? Str::plural('week', $days / 7, prependCount: true) : Str::plural('day', $days, prependCount: true);
    }

    /** The cut-off as "H:i" (24-hour), e.g. "17:00". */
    public static function cutoffTime(): string
    {
        return (string) config('cooltek.booking.cutoff_time');
    }

    /** The cut-off as people say it, e.g. "5 PM". */
    public static function cutoffLabel(): string
    {
        $time = CarbonImmutable::createFromFormat('H:i', self::cutoffTime());

        return $time->format($time->minute === 0 ? 'g A' : 'g:i A');
    }
}
