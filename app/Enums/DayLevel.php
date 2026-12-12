<?php

namespace App\Enums;

/**
 * Whether a day takes requests for one service (business rule "Day availability", Table 5.2).
 * Open until the day's confirmed work reaches the service's daily guide, then Full (requests go on
 * the waiting list). Not available on the days of the week the shop does not take bookings, and on
 * days the Administrator marks so. The Administrator's marks (Available, Not available) are stored
 * in day_status.status with the same values.
 */
enum DayLevel: string
{
    case Open = 'open';
    case Full = 'full';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Open'),
            self::Full => __('Full'),
            self::Closed => __('Not available'),
        };
    }

    /** One word, for narrow places such as the 7-day week strip. Normal days show none. */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Open => '',
            self::Full => __('Full'),
            self::Closed => __('Closed'),
        };
    }

    /** What the Administrator picks when marking a day by hand. */
    public function markLabel(): string
    {
        return match ($this) {
            self::Open => __('Available'),
            self::Full => __('Full'),
            self::Closed => __('Not available'),
        };
    }

    public function acceptsRequests(): bool
    {
        return $this !== self::Closed;
    }

    /**
     * The most limiting of the given levels (Open, then Full, then Not available). A booking with
     * several services needs room in each of them, so its day is as limited as its fullest service.
     */
    public static function worst(self ...$levels): self
    {
        $order = self::cases();

        return array_reduce(
            $levels,
            fn (self $worst, self $level): self => array_search($level, $order, true) > array_search($worst, $order, true) ? $level : $worst,
            self::Open,
        );
    }

    /** Staff must tick "Accept anyway" to put a job on a Full or Not available day. */
    public function needsOverride(): bool
    {
        return $this === self::Full || $this === self::Closed;
    }
}
