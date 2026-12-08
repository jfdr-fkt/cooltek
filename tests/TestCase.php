<?php

namespace Tests;

use App\Http\Middleware\ProtectFromBots;
use App\Models\Barangay;
use App\Models\ServiceArea;
use App\Models\ServiceType;
use Database\Seeders\BarangaySeeder;
use Database\Seeders\ServiceAreaSeeder;
use Database\Seeders\ServiceTypeSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Crypt;

abstract class TestCase extends BaseTestCase
{
    /** Services and towns from the interview (Cleaning, Repair, Installation; 7 towns + Other) with their barangays. */
    protected function seedReferenceData(): void
    {
        $this->seed([ServiceAreaSeeder::class, BarangaySeeder::class, ServiceTypeSeeder::class]);
    }

    protected function service(string $name): ServiceType
    {
        return ServiceType::where('type_name', $name)->firstOrFail();
    }

    protected function area(string $name): ServiceArea
    {
        return ServiceArea::where('area_name', $name)->firstOrFail();
    }

    protected function barangay(string $areaName, string $name): Barangay
    {
        return $this->area($areaName)->barangays()->where('barangay_name', $name)->firstOrFail();
    }

    /** Bot-trap fields of a form that was opened $secondsAgo seconds ago. */
    protected function botTrap(int $secondsAgo = 10, string $honeypot = ''): array
    {
        return [
            ProtectFromBots::HONEYPOT => $honeypot,
            ProtectFromBots::TIMESTAMP => Crypt::encryptString((string) (now()->getTimestamp() - $secondsAgo)),
        ];
    }
}
