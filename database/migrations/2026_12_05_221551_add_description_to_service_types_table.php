<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Short public description of each service, shown on the home page and editable in Settings. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_types', function (Blueprint $table) {
            $table->string('description', 160)->nullable()->after('type_name');
        });

        // Starting text for the three services from the interview; the Administrator can change it.
        $defaults = [
            'Cleaning' => 'Deep cleaning of filters, coils and drain so your aircon cools well and uses less power.',
            'Repair / Troubleshooting' => 'Not cooling, leaking or noisy? We find the problem and fix it on site.',
            'Installation' => 'New unit setup with proper mounting, piping and testing. Any location.',
        ];

        foreach ($defaults as $name => $description) {
            DB::table('service_types')->where('type_name', $name)->whereNull('description')->update(['description' => $description]);
        }
    }

    public function down(): void
    {
        Schema::table('service_types', function (Blueprint $table) {
            $table->dropColumn('description');
        });
    }
};
