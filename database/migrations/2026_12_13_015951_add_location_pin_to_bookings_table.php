<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The optional map pin of the place where the job is done ("latitude,longitude"), so the technician's
 * Directions lead to the house itself rather than a guess from the typed address. Encrypted at rest
 * like service_address (TEXT), and erased with it on a deletion request.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->text('location_pin')->nullable()->after('service_address');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('location_pin');
        });
    }
};
