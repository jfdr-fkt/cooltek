<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Days are now Open, Full or Not available ("Getting busy" is gone). A day the Administrator had
 * marked Busy is simply open again; one marked Full by hand becomes Not available, the mark that
 * stops new requests. Full itself stays for days that reach their daily guide by bookings.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('day_status')->where('status', 'busy')->delete();
        DB::table('day_status')->where('status', 'full')->update(['status' => 'closed']);
    }

    public function down(): void
    {
        // The old marks cannot be told apart from new ones: nothing to restore.
    }
};
