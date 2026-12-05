<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Table 8.14 followups */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('followups', function (Blueprint $table) {
            $table->increments('followup_id');
            $table->unsignedInteger('unit_id')->nullable();
            $table->unsignedInteger('booking_id')->nullable();
            $table->unsignedInteger('handled_by')->nullable();
            $table->enum('reason', ['yearly_cleaning', 'warranty_ending', 'waitlist_slot']);
            $table->date('due_date');
            $table->enum('status', ['pending', 'called', 'booked', 'skipped'])->default('pending');
            $table->dateTime('handled_at')->nullable();

            $table->foreign('unit_id')->references('unit_id')->on('ac_units')->cascadeOnDelete();
            $table->foreign('booking_id')->references('booking_id')->on('bookings')->cascadeOnDelete();
            $table->foreign('handled_by')->references('user_id')->on('users')->nullOnDelete();
            $table->index(['status', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('followups');
    }
};
