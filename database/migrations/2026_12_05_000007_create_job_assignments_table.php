<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Table 8.9 job_assignments */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_assignments', function (Blueprint $table) {
            $table->increments('assignment_id');
            $table->unsignedInteger('booking_id');
            $table->unsignedInteger('technician_id');
            $table->dateTime('assigned_at')->useCurrent();

            $table->foreign('booking_id')->references('booking_id')->on('bookings')->cascadeOnDelete();
            $table->foreign('technician_id')->references('user_id')->on('users')->restrictOnDelete();
            $table->unique(['booking_id', 'technician_id']);
            $table->index('technician_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_assignments');
    }
};
