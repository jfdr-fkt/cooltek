<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Addresses that match the town: each serviced town gets its official list of barangays
 * (BarangaySeeder), and a booking stores the barangay picked from the chosen town's list.
 * service_areas.locality is the town and province as written in a full address
 * ("Mabini, Davao de Oro"), so the map opens the right place.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_areas', function (Blueprint $table) {
            $table->string('locality', 100)->nullable()->after('area_name');
        });

        Schema::create('barangays', function (Blueprint $table) {
            $table->increments('barangay_id');
            $table->unsignedInteger('area_id');
            $table->string('barangay_name', 80);

            $table->foreign('area_id')->references('area_id')->on('service_areas')->cascadeOnDelete();
            $table->unique(['area_id', 'barangay_name']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            // Empty for "Other location" (installation anywhere), whose address is typed in full.
            $table->unsignedInteger('barangay_id')->nullable()->after('area_id');
            $table->foreign('barangay_id')->references('barangay_id')->on('barangays')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropForeign(['barangay_id']);
            $table->dropColumn('barangay_id');
        });

        Schema::dropIfExists('barangays');

        Schema::table('service_areas', function (Blueprint $table) {
            $table->dropColumn('locality');
        });
    }
};
