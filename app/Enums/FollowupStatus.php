<?php

namespace App\Enums;

/** Where a follow-up call stands: still to call, or how it ended. */
enum FollowupStatus: string
{
    case Pending = 'pending';
    case Called = 'called';
    case Booked = 'booked';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('To call'),
            self::Called => __('Called'),
            self::Booked => __('Booked'),
            self::Skipped => __('Skipped'),
        };
    }
}
