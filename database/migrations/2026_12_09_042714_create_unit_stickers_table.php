<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * QR codes for aircon units. The shop prints sheets of stickers (batch_no); after a job the
 * technician sticks one on the unit and types its short code, which links it (unit_id). A unit
 * with no sticker gets a code without a sheet, shown on the customer's status page.
 *
 * code is the secret in the QR link: encrypted at rest and found through code_hash (SHA-256 of
 * a 24-character random code, so it cannot be guessed back). short_code is printed for staff.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_stickers', function (Blueprint $table) {
            $table->increments('sticker_id');
            $table->unsignedInteger('unit_id')->nullable()->index();
            $table->text('code');
            $table->char('code_hash', 64)->unique();
            $table->string('short_code', 9)->unique();
            $table->unsignedInteger('batch_no')->nullable()->index();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('linked_at')->nullable();
            $table->dateTime('retired_at')->nullable();

            $table->foreign('unit_id')->references('unit_id')->on('ac_units')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_stickers');
    }
};
