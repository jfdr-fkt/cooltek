<?php

namespace App\Enums;

enum WarrantyType: string
{
    case ShopService = 'shop_service';
    case CitiParts = 'citi_parts';
    case CitiCompressor = 'citi_compressor';

    public function label(): string
    {
        return match ($this) {
            self::ShopService => 'Shop warranty (3 months)',
            self::CitiParts => 'Citi Hardware parts (1 year)',
            self::CitiCompressor => 'Citi Hardware compressor (5 years)',
        };
    }
}
