<?php

namespace App\Enums;

/**
 * Busy level of a day for one service (business rule "Busy level", Table 5.2).
 * The same values are stored in day_status.status when the Administrator
 * overrides a day.
 */
enum DayLevel: string
{
    case Open = 'open';
    case Busy = 'busy';
    case Full = 'full';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Busy => 'Getting busy',
            self::Full => 'Full',
            self::Closed => 'Closed',
        };
    }

    /** One word, for narrow places such as the 7-day week strip. */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Busy => 'Busy',
            default => $this->label(),
        };
    }

    /** Colors are paired with a text label, so color is never the only signal. */
    public function classes(): string
    {
        return match ($this) {
            self::Open => 'bg-emerald-50 border-emerald-600 text-emerald-900',
            self::Busy => 'bg-amber-50 border-amber-600 text-amber-900',
            self::Full => 'bg-rose-50 border-rose-600 text-rose-900',
            self::Closed => 'bg-slate-100 border-slate-400 text-slate-700',
        };
    }

    public function barClasses(): string
    {
        return match ($this) {
            self::Open => 'bg-emerald-600',
            self::Busy => 'bg-amber-500',
            self::Full => 'bg-rose-600',
            self::Closed => 'bg-slate-400',
        };
    }

    public function acceptsRequests(): bool
    {
        return $this !== self::Closed;
    }

    /**
     * The most limiting of the given levels (Open, then Getting busy, Full, Closed). A booking with
     * several services needs room in each of them, so its day is as busy as its busiest service.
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

    /** Staff must tick "Accept anyway" to put a job on a Full or Closed day. */
    public function needsOverride(): bool
    {
        return $this === self::Full || $this === self::Closed;
    }
}
