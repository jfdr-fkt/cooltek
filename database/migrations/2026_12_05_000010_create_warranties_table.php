<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Table 8.12 warranties */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warranties', function (Blueprint $table) {
            $table->increments('warranty_id');
            $table->unsignedInteger('unit_id');
            $table->unsignedInteger('booking_id')->nullable();
            $table->enum('warranty_type', ['shop_service', 'citi_parts', 'citi_compressor']);
            $table->date('start_date');
            $table->date('end_date');
            $table->enum('status', ['active', 'expired', 'void'])->default('active');
            $table->string('void_reason', 120)->nullable();

            $table->foreign('unit_id')->references('unit_id')->on('ac_units')->cascadeOnDelete();
            $table->foreign('booking_id')->references('booking_id')->on('bookings')->nullOnDelete();
            $table->index(['status', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranties');
    }
};
