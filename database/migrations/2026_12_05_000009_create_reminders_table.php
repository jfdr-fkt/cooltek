<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Table 8.11 reminders (job alarms; used by the alarm feature in the next phase). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reminders', function (Blueprint $table) {
            $table->increments('reminder_id');
            $table->unsignedInteger('booking_id');
            $table->unsignedInteger('user_id');
            $table->dateTime('remind_at');
            $table->enum('status', ['pending', 'sent', 'acknowledged', 'snoozed'])->default('pending');
            $table->enum('response', ['on_it', 'delay', 'send_tech'])->nullable();
            $table->dateTime('responded_at')->nullable();

            $table->foreign('booking_id')->references('booking_id')->on('bookings')->cascadeOnDelete();
            $table->foreign('user_id')->references('user_id')->on('users')->cascadeOnDelete();
            $table->index(['status', 'remind_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminders');
    }
};
