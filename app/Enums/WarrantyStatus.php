<?php

namespace App\Enums;

enum WarrantyStatus: string
{
    case Active = 'active';
    case Expired = 'expired';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Expired => __('Expired'),
            self::Void => __('Void'),
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Active => 'bg-emerald-100 text-emerald-900',
            self::Expired => 'bg-slate-200 text-slate-800',
            self::Void => 'bg-rose-100 text-rose-900',
        };
    }
}
