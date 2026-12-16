<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ClearOldIpAddressesTest extends TestCase
{
    use RefreshDatabase;

    public function test_ip_addresses_older_than_90_days_are_deleted_and_the_log_rows_stay(): void
    {
        $old = $this->logAt(now()->subDays(91));
        $recent = $this->logAt(now()->subDays(89));

        $this->artisan('cooltek:clear-old-ips')->assertSuccessful();

        $this->assertNull($old->fresh()->ip_address);
        $this->assertSame('203.0.113.7', $recent->fresh()->ip_address);
        $this->assertSame('booking.requested', $old->fresh()->action);
        $this->assertSame(2, ActivityLog::count());
    }

    public function test_the_clean_up_runs_every_hour(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'cooltek:clear-old-ips'));

        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
    }

    private function logAt(Carbon $loggedAt): ActivityLog
    {
        return ActivityLog::create([
            'action' => 'booking.requested',
            'module' => 'bookings',
            'record_id' => 1,
            'ip_address' => '203.0.113.7',
            'logged_at' => $loggedAt,
        ]);
    }
}
