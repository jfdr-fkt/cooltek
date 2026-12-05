<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * New table (not in the initial ERD): data subject requests under RA 10173.
 * A customer can ask for a copy, a correction, or deletion of their data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_requests', function (Blueprint $table) {
            $table->increments('request_id');
            $table->string('reference_code', 10)->unique();
            $table->unsignedInteger('customer_id')->nullable();
            $table->string('full_name', 100);
            $table->text('contact_number');           // encrypted
            $table->char('contact_hash', 64)->index();
            $table->enum('request_type', ['access', 'correction', 'deletion']);
            $table->text('details')->nullable();      // encrypted
            $table->enum('status', ['pending', 'completed', 'rejected'])->default('pending');
            $table->unsignedInteger('handled_by')->nullable();
            $table->string('resolution_note', 255)->nullable();
            $table->dateTime('handled_at')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('customer_id')->references('customer_id')->on('customers')->nullOnDelete();
            $table->foreign('handled_by')->references('user_id')->on('users')->nullOnDelete();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_requests');
    }
};
