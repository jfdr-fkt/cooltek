<?php

namespace App\Enums;

/** Why a customer is on the follow-up call list (S11). */
enum FollowupReason: string
{
    case YearlyCleaning = 'yearly_cleaning';
    case WarrantyEnding = 'warranty_ending';
    case WaitlistSlot = 'waitlist_slot';

    public function label(): string
    {
        return match ($this) {
            self::YearlyCleaning => __('Cleaning due'),
            self::WarrantyEnding => __('Warranty ending'),
            self::WaitlistSlot => __('Day has room now'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::YearlyCleaning => 'sparkles',
            self::WarrantyEnding => 'shield',
            self::WaitlistSlot => 'hourglass',
        };
    }
}
