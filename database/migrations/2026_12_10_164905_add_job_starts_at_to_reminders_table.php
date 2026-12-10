<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which job time an alarm was for. An answer stops the alarms for that time only: when a job is
 * delayed to a later time, the alarms start again before the new time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reminders', function (Blueprint $table) {
            $table->dateTime('job_starts_at')->nullable()->after('user_id');
            $table->index(['booking_id', 'job_starts_at']);
        });
    }

    public function down(): void
    {
        Schema::table('reminders', function (Blueprint $table) {
            $table->dropIndex(['booking_id', 'job_starts_at']);
            $table->dropColumn('job_starts_at');
        });
    }
};
