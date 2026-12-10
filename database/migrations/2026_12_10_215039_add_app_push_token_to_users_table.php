<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Cooltek Staff Android app's push address (its Firebase installation ID), kept encrypted like
 * the browser subscription. The hash finds the same phone under another account, since one phone
 * rings for one person: the last one who logged in on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('app_push_token')->nullable()->after('push_subscription');
            $table->string('app_push_token_hash', 64)->nullable()->unique()->after('app_push_token');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['app_push_token_hash']);
            $table->dropColumn(['app_push_token', 'app_push_token_hash']);
        });
    }
};
