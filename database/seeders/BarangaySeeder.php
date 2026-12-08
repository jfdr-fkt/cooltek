<?php

namespace Database\Seeders;

use App\Models\Barangay;
use App\Models\ServiceArea;
use Illuminate\Database\Seeder;

/**
 * Barangays of each serviced town, from the Philippine Standard Geographic Code (PSA, PSGC).
 * "Tibungco (Bunawan)" is the Bunawan District of Davao City. Confirm with client.
 * "Other location" has none: its address is typed in full.
 */
class BarangaySeeder extends Seeder
{
    /** @var array<string, list<string>> */
    public const BARANGAYS = [
        'Tagum' => ['Apokon', 'Bincungan', 'Busaon', 'Canocotan', 'Cuambogan', 'La Filipina', 'Liboganon', 'Madaum', 'Magdum', 'Magugpo East', 'Magugpo North', 'Magugpo Poblacion', 'Magugpo South', 'Magugpo West', 'Mankilam', 'New Balamban', 'Nueva Fuerza', 'Pagsabangan', 'Pandapan', 'San Agustin', 'San Isidro', 'San Miguel', 'Visayan Village'],
        'Mawab' => ['Andili', 'Bawani', 'Concepcion', 'Malinawon', 'Nueva Visayas', 'Nuevo Iloco', 'Poblacion', 'Salvacion', 'Saosao', 'Sawangan', 'Tuboran'],
        'Panabo' => ['A. O. Floirendo', 'Buenavista', 'Cacao', 'Cagangohan', 'Consolacion', 'Dapco', 'Datu Abdul Dadia', 'Gredu (Pob.)', 'J.P. Laurel', 'Kasilak', 'Katipunan', 'Katualan', 'Kauswagan', 'Kiotoy', 'Little Panay', 'Lower Panaga', 'Mabunao', 'Maduao', 'Malativas', 'Manay', 'Nanyo', 'New Malaga', 'New Malitbog', 'New Pandan (Pob.)', 'New Visayas', 'Quezon', 'Salvacion', 'San Francisco (Pob.)', 'San Nicolas', 'San Pedro', 'San Roque', 'San Vicente', 'Santa Cruz', 'Santo Niño (Pob.)', 'Sindaton', 'Southern Davao', 'Tagpore', 'Tibungol', 'Upper Licanan', 'Waterfall'],
        'Tibungco (Bunawan)' => ['Alejandra Navarro', 'Bunawan (Pob.)', 'Gatungan', 'Ilang', 'Mahayag', 'Mudiang', 'Panacan', 'San Isidro', 'Tibungco'],
        'Maco' => ['Anibongan', 'Anislagan', 'Binuangan', 'Bucana', 'Calabcab', 'Concepcion', 'Dumlan', 'Elizalde', 'Gubatan', 'Hijo', 'Kinuban', 'Langgam', 'Lapu-lapu', 'Libay-libay', 'Limbo', 'Lumatab', 'Magangit', 'Mainit', 'Malamodao', 'Manipongol', 'Mapaang', 'Masara', 'New Asturias', 'New Barili', 'New Leyte', 'New Visayas', 'Panangan', 'Pangi', 'Panibasan', 'Panoraon', 'Poblacion', 'San Juan', 'San Roque', 'Sangab', 'Tagbaros', 'Taglawig', 'Teresa'],
        'Pantukan' => ['Araibo', 'Bongabong', 'Bongbong', 'Kingking (Pob.)', 'Las Arenas', 'Magnaga', 'Matiao', 'Napnapan', 'P. Fuentes', 'Tag-Ugpo', 'Tagdangua', 'Tambongon', 'Tibagon'],
        'Mabini' => ['Anitapan', 'Cabuyuan', 'Cadunan', 'Cuambog (Pob.)', 'Del Pilar', 'Golden Valley', 'Libodon', 'Pangibiran', 'Pindasan', 'San Antonio', 'Tagnanan'],
    ];

    public function run(): void
    {
        $areas = ServiceArea::whereIn('area_name', array_keys(self::BARANGAYS))->pluck('area_id', 'area_name');

        foreach (self::BARANGAYS as $areaName => $names) {
            if (! $areas->has($areaName)) {
                continue;
            }

            Barangay::upsert(
                array_map(fn (string $name): array => ['area_id' => $areas[$areaName], 'barangay_name' => $name], $names),
                ['area_id', 'barangay_name'],
            );
        }
    }
}
