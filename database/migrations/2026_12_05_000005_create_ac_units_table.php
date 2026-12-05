<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Table 8.7 ac_units */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ac_units', function (Blueprint $table) {
            $table->increments('unit_id');
            $table->unsignedInteger('customer_id');
            $table->string('brand', 50);
            $table->string('model', 80);
            $table->boolean('bought_at_citi')->default(false);
            $table->string('citi_receipt_no', 30)->nullable();
            $table->date('purchase_date')->nullable();
            $table->boolean('installed_by_shop')->default(false);
            $table->date('install_date')->nullable();

            $table->foreign('customer_id')->references('customer_id')->on('customers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ac_units');
    }
};
