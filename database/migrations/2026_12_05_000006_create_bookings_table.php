<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 8.8 bookings.
 *
 * service_address is encrypted at rest (TEXT). admin_note keeps the reason for a
 * decline, delay or cancellation so that every request ends with a recorded decision.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->increments('booking_id');
            $table->unsignedInteger('customer_id');
            $table->unsignedInteger('service_type_id');
            $table->unsignedInteger('area_id');
            $table->unsignedInteger('unit_id')->nullable();
            $table->unsignedInteger('confirmed_by')->nullable();
            $table->string('reference_code', 10)->unique();
            $table->enum('source', ['link', 'call', 'messenger']);
            $table->text('service_address');
            $table->date('preferred_date');
            $table->date('scheduled_date')->nullable();
            $table->time('scheduled_time')->nullable();
            $table->unsignedTinyInteger('units_count')->default(1);
            $table->text('problem_description')->nullable();
            $table->string('admin_note', 255)->nullable();
            $table->enum('status', [
                'pending', 'waitlisted', 'confirmed', 'scheduled', 'delayed',
                'in_progress', 'completed', 'cancelled', 'declined',
            ])->default('pending');
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('customer_id')->references('customer_id')->on('customers')->restrictOnDelete();
            $table->foreign('service_type_id')->references('service_type_id')->on('service_types')->restrictOnDelete();
            $table->foreign('area_id')->references('area_id')->on('service_areas')->restrictOnDelete();
            $table->foreign('unit_id')->references('unit_id')->on('ac_units')->nullOnDelete();
            $table->foreign('confirmed_by')->references('user_id')->on('users')->nullOnDelete();

            // Busy level: confirmed load per service per day.
            $table->index(['scheduled_date', 'service_type_id', 'status']);
            // Request queues: pending and waiting list in arrival order.
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
