<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 8.3 customers.
 *
 * contact_number and address are encrypted at rest (AES-256), so they are TEXT.
 * contact_hash is a keyed HMAC-SHA256 "blind index" of the normalized number,
 * which lets the system find a customer by phone without storing it in plain text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->increments('customer_id');
            $table->unsignedInteger('area_id');
            $table->string('full_name', 100);
            $table->text('contact_number')->nullable();
            $table->char('contact_hash', 64)->nullable()->unique();
            $table->text('address')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('area_id')->references('area_id')->on('service_areas')->restrictOnDelete();
            $table->index('full_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
