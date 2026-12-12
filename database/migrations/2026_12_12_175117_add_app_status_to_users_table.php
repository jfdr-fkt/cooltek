<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the Cooltek Staff app last said about its phone: which of the things an alarm needs are
 * allowed (notifications, the lock screen, working with the screen off, starting by itself) and
 * when it said so. The Staff page shows it, so the administrator knows whose alarms will ring.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('app_status')->nullable()->after('app_push_token_hash');
            $table->timestamp('app_checked_at')->nullable()->after('app_status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['app_status', 'app_checked_at']);
        });
    }
};
