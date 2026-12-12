<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Technician = 'technician';

    public function label(): string
    {
        return match ($this) {
            self::Admin => __('Administrator'),
            self::Technician => __('Technician'),
        };
    }
}
