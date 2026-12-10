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
            self::Pending => 'To call',
            self::Called => 'Called',
            self::Booked => 'Booked',
            self::Skipped => 'Skipped',
        };
    }
}
