<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * New table (not in the initial ERD): photos and videos shown on the public home
 * page, managed by the Administrator. Files live on the "media" disk; only their
 * generated paths are stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_items', function (Blueprint $table) {
            $table->increments('media_id');
            $table->enum('placement', ['hero', 'service', 'gallery']);
            $table->unsignedInteger('service_type_id')->nullable(); // set when placement = service
            $table->enum('kind', ['image', 'video']);
            $table->string('path', 120);
            $table->string('thumb_path', 120)->nullable();           // smaller copy of an image
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->string('alt_text', 150);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->unsignedInteger('uploaded_by');
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('service_type_id')->references('service_type_id')->on('service_types')->cascadeOnDelete();
            $table->foreign('uploaded_by')->references('user_id')->on('users')->restrictOnDelete();
            $table->index(['placement', 'is_visible', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_items');
    }
};
