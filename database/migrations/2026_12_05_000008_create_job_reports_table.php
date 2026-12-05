<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Table 8.10 job_reports (payment_reference is encrypted at rest). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_reports', function (Blueprint $table) {
            $table->increments('report_id');
            $table->unsignedInteger('booking_id')->unique();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->text('findings')->nullable();
            $table->text('work_done')->nullable();
            $table->decimal('assessed_price', 10, 2)->nullable();
            $table->enum('payment_method', ['cash', 'gcash'])->nullable();
            $table->decimal('amount_paid', 10, 2)->nullable();
            $table->text('payment_reference')->nullable();

            $table->foreign('booking_id')->references('booking_id')->on('bookings')->cascadeOnDelete();
            $table->index('finished_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_reports');
    }
};
