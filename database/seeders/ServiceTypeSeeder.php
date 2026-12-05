<?php

namespace Database\Seeders;

use App\Models\ServiceType;
use Illuminate\Database\Seeder;

/** Services and rough daily guides from the interview (about 5 houses cleaning, about 5 units installation). */
class ServiceTypeSeeder extends Seeder
{
    public function run(): void
    {
        $services = [
            ['type_name' => 'Cleaning', 'daily_guide' => 5, 'guide_unit' => 'jobs',
                'description' => 'Deep cleaning of filters, coils and drain so your aircon cools well and uses less power.'],
            ['type_name' => 'Repair / Troubleshooting', 'daily_guide' => null, 'guide_unit' => 'jobs',
                'description' => 'Not cooling, leaking or noisy? We find the problem and fix it on site.'],
            ['type_name' => 'Installation', 'daily_guide' => 5, 'guide_unit' => 'units',
                'description' => 'New unit setup with proper mounting, piping and testing. Any location.'],
        ];

        foreach ($services as $service) {
            ServiceType::updateOrCreate(['type_name' => $service['type_name']], $service + ['status' => 'active']);
        }
    }
}
