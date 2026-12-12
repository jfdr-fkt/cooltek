<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;

/**
 * The days a customer can ask for on the booking page: from tomorrow up to two weeks ahead, on the
 * days of the week the shop takes bookings. Requests for tomorrow close at the cut-off (5 PM unless
 * the Administrator sets another time) so the team can plan the day; after it, the first day
 * offered is the day after tomorrow. Both are set on the Settings page (table settings).
 */
final class BookingWindow
{
    public const OPEN_DAYS = 'booking.open_days';

    public const CUTOFF = 'booking.cutoff_time';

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

        return $days % 7 === 0
            ? trans_choice(':count week|:count weeks', $days / 7, ['count' => $days / 7])
            : trans_choice(':count day|:count days', $days, ['count' => $days]);
    }

    /** The cut-off as "H:i" (24-hour), e.g. "17:00". */
    public static function cutoffTime(): string
    {
        return Setting::valueOf(self::CUTOFF) ?? (string) config('cooltek.booking.cutoff_time');
    }

    /**
     * The days of the week the shop takes bookings, as ISO numbers (1 = Monday ... 7 = Sunday).
     *
     * @return list<int>
     */
    public static function openWeekdays(): array
    {
        $saved = Setting::valueOf(self::OPEN_DAYS);
        $days = array_map('intval', $saved === null ? (array) config('cooltek.booking.open_days') : explode(',', $saved));
        $days = array_values(array_unique(array_filter($days, fn (int $day): bool => $day >= 1 && $day <= 7)));
        sort($days);

        return $days;
    }

    public static function isOpenOn(CarbonInterface $day): bool
    {
        return in_array($day->isoWeekday(), self::openWeekdays(), true);
    }

    /** The open days as people say them: "every day", "Monday to Saturday", "Monday, Wednesday and Friday". */
    public static function openDaysLabel(): string
    {
        $days = self::openWeekdays();
        $name = fn (int $day): string => CarbonImmutable::create(2024, 1, $day)->translatedFormat('l'); // 1 Jan 2024 was a Monday

        if (count($days) === 7) {
            return __('every day');
        }

        if (count($days) > 2 && $days === range($days[0], end($days))) {
            return __(':from to :to', ['from' => $name($days[0]), 'to' => $name(end($days))]);
        }

        return Arr::join(array_map($name, $days), ', ', ' '.__('and').' ');
    }

    /** The cut-off as people say it, e.g. "5 PM". */
    public static function cutoffLabel(): string
    {
        $time = CarbonImmutable::createFromFormat('H:i', self::cutoffTime());

        return $time->format($time->minute === 0 ? 'g A' : 'g:i A');
    }
}
