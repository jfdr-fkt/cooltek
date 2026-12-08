<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Initial data before go-live (Table 8.18): service types, service areas with their barangays
 * and staff accounts.
 * Demo bookings are separate: php artisan db:seed --class=DemoSeeder (local only).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ServiceAreaSeeder::class,
            BarangaySeeder::class,
            ServiceTypeSeeder::class,
            StaffSeeder::class,
        ]);
    }
}
