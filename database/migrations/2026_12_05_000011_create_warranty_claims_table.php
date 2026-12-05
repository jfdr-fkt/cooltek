<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Table 8.13 warranty_claims */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warranty_claims', function (Blueprint $table) {
            $table->increments('claim_id');
            $table->unsignedInteger('warranty_id');
            $table->unsignedInteger('claim_booking_id')->nullable();
            $table->unsignedInteger('decided_by')->nullable();
            $table->enum('claim_reason', ['leaking', 'accidental_damage', 'other']);
            $table->enum('result', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('remarks')->nullable();
            $table->dateTime('filed_at')->useCurrent();

            $table->foreign('warranty_id')->references('warranty_id')->on('warranties')->cascadeOnDelete();
            $table->foreign('claim_booking_id')->references('booking_id')->on('bookings')->nullOnDelete();
            $table->foreign('decided_by')->references('user_id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranty_claims');
    }
};
