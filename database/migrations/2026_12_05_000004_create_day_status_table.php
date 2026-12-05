<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Table 8.6 day_status: Administrator override of a day's busy level. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('day_status', function (Blueprint $table) {
            $table->increments('day_status_id');
            $table->unsignedInteger('service_type_id')->nullable(); // null = all services
            $table->unsignedInteger('set_by');
            $table->date('status_date');
            $table->enum('status', ['open', 'busy', 'full', 'closed']);
            $table->string('note', 120)->nullable();

            $table->foreign('service_type_id')->references('service_type_id')->on('service_types')->cascadeOnDelete();
            $table->foreign('set_by')->references('user_id')->on('users')->restrictOnDelete();
            $table->index(['status_date', 'service_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('day_status');
    }
};
