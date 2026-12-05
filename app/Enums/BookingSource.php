<?php

namespace App\Enums;

enum BookingSource: string
{
    case Link = 'link';
    case Call = 'call';
    case Messenger = 'messenger';

    public function label(): string
    {
        return match ($this) {
            self::Link => 'Booking link',
            self::Call => 'Phone call',
            self::Messenger => 'Messenger',
        };
    }
}
