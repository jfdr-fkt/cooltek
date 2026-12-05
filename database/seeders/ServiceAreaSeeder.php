<?php

namespace Database\Seeders;

use App\Models\ServiceArea;
use Illuminate\Database\Seeder;

/** Service coverage from the interview (Table 2.1). */
class ServiceAreaSeeder extends Seeder
{
    public function run(): void
    {
        $servicing = ['Tagum', 'Mawab', 'Panabo', 'Tibungco (Bunawan)', 'Maco', 'Pantukan', 'Mabini'];

        foreach ($servicing as $name) {
            ServiceArea::updateOrCreate(['area_name' => $name], ['servicing_covered' => true, 'status' => 'active']);
        }

        // Installation is accepted from any location, for the administrator's approval.
        ServiceArea::updateOrCreate(['area_name' => 'Other location'], ['servicing_covered' => false, 'status' => 'active']);
    }
}
