<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The last service before Cooltek, from imported records (CSV import, Table 8.17). Jobs done
 * through Cooltek are bookings; these two columns cover the logbook years, so warranties and the
 * yearly cleaning call still work for customers the shop served before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ac_units', function (Blueprint $table) {
            $table->unsignedInteger('last_service_type_id')->nullable()->after('install_date');
            $table->date('last_service_date')->nullable()->after('last_service_type_id');

            $table->foreign('last_service_type_id')->references('service_type_id')->on('service_types')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ac_units', function (Blueprint $table) {
            $table->dropForeign(['last_service_type_id']);
            $table->dropColumn(['last_service_type_id', 'last_service_date']);
        });
    }
};
