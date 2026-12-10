<?php

namespace App\Enums;

/** How someone answered a job alarm (Table 5.2, Job alarm). Any answer stops the repeats. */
enum AlarmResponse: string
{
    case OnIt = 'on_it';
    case Delay = 'delay';
    case SendTech = 'send_tech';

    public function label(): string
    {
        return match ($this) {
            self::OnIt => 'On it',
            self::Delay => 'Delayed',
            self::SendTech => 'Technician sent',
        };
    }
}
