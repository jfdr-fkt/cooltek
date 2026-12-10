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

        // No catch-all "Other location": requests come from the towns above. (An installation-only
        // place can still be added in Settings; an old catch-all is switched off here.)
        ServiceArea::query()->where('area_name', 'Other location')->update(['status' => 'inactive']);
    }
}
