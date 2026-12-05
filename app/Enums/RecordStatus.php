<?php

namespace App\Enums;

/** active / inactive flag shared by users, service_types and service_areas. */
enum RecordStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
