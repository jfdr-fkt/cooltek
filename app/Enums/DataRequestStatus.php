<?php

namespace App\Enums;

enum DataRequestStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Completed => __('Completed'),
            self::Rejected => __('Rejected'),
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-100 text-amber-900',
            self::Completed => 'bg-emerald-100 text-emerald-900',
            self::Rejected => 'bg-slate-200 text-slate-800',
        };
    }
}
