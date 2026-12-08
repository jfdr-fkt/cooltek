<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * booking_services: the services in one booking, each with its own number of units
 * (for example cleaning of 3 units, repair of 1 and installation of 2, in one visit).
 *
 * bookings.service_type_id and bookings.units_count stay as in Table 8.8: they hold the first
 * service and the total units, for lists and sorting. This table is what the busy level counts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_services', function (Blueprint $table) {
            $table->increments('booking_service_id');
            $table->unsignedInteger('booking_id');
            $table->unsignedInteger('service_type_id');
            $table->unsignedTinyInteger('units_count')->default(1);

            $table->foreign('booking_id')->references('booking_id')->on('bookings')->cascadeOnDelete();
            $table->foreign('service_type_id')->references('service_type_id')->on('service_types')->restrictOnDelete();
            $table->unique(['booking_id', 'service_type_id']);
            // Busy level: load per service per day.
            $table->index('service_type_id');
        });

        // Every existing booking becomes one line with its own service and unit count.
        DB::statement('insert into booking_services (booking_id, service_type_id, units_count) select booking_id, service_type_id, units_count from bookings');
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_services');
    }
};
