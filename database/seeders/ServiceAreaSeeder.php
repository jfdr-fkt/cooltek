<?php

namespace Database\Seeders;

use App\Models\ServiceArea;
use Illuminate\Database\Seeder;

/** Service coverage from the interview (Table 2.1). */
class ServiceAreaSeeder extends Seeder
{
    public function run(): void
    {
        // Town => how it ends a full address, so the map opens the right place.
        $servicing = [
            'Tagum' => 'Tagum City, Davao del Norte',
            'Mawab' => 'Mawab, Davao de Oro',
            'Panabo' => 'Panabo City, Davao del Norte',
            'Tibungco (Bunawan)' => 'Davao City',
            'Maco' => 'Maco, Davao de Oro',
            'Pantukan' => 'Pantukan, Davao de Oro',
            'Mabini' => 'Mabini, Davao de Oro',
        ];

        foreach ($servicing as $name => $locality) {
            ServiceArea::updateOrCreate(['area_name' => $name], ['locality' => $locality, 'servicing_covered' => true, 'status' => 'active']);
        }

        // Installation is accepted from any location, for the administrator's approval.
        ServiceArea::updateOrCreate(['area_name' => 'Other location'], ['locality' => null, 'servicing_covered' => false, 'status' => 'active']);
    }
}
