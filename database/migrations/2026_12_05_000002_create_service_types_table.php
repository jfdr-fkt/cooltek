<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Table 8.4 service_types (+ guide_unit: what the daily guide counts). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_types', function (Blueprint $table) {
            $table->increments('service_type_id');
            $table->string('type_name', 50)->unique();
            $table->unsignedSmallInteger('daily_guide')->nullable();
            $table->enum('guide_unit', ['jobs', 'units'])->default('jobs');
            $table->enum('status', ['active', 'inactive'])->default('active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_types');
    }
};
