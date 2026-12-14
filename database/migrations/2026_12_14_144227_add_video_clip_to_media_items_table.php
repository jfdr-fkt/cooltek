<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The part of a video that plays (seconds from its start), chosen when it is uploaded. The file is
 * kept whole (the server has no video software to cut it); the page skips what is outside the part.
 * A video's cover picture is stored in thumb_path.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_items', function (Blueprint $table) {
            $table->decimal('clip_start', 6, 1)->nullable()->after('height');
            $table->decimal('clip_end', 6, 1)->nullable()->after('clip_start');
        });
    }

    public function down(): void
    {
        Schema::table('media_items', function (Blueprint $table) {
            $table->dropColumn(['clip_start', 'clip_end']);
        });
    }
};
