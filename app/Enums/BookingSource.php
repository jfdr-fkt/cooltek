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
            self::Link => __('Booking link'),
            self::Call => __('Phone call'),
            self::Messenger => __('Messenger'),
        };
    }
}
