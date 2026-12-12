<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Barangay;
use App\Models\ServiceArea;
use App\Models\ServiceType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** First start of a real installation: starter lists and one real administrator (cooltek:install). */
class InstallCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_installation_gets_the_starter_lists_and_one_administrator(): void
    {
        $this->artisan('cooltek:install', ['--name' => 'Ana Cruz', '--number' => '0917 123 4567'])
            ->expectsOutputToContain('Temporary password')
            ->assertSuccessful();

        $this->assertTrue(ServiceArea::query()->exists());
        $this->assertTrue(Barangay::query()->exists());
        $this->assertTrue(ServiceType::query()->exists());

        $admin = User::sole();
        $this->assertSame('Ana Cruz', $admin->full_name);
        $this->assertSame('09171234567', $admin->contact_number);
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue($admin->must_change_password);
        $this->assertDatabaseHas('activity_logs', ['action' => 'staff.created_console', 'record_id' => $admin->user_id]);
    }

    public function test_running_it_again_keeps_the_admins_changes_and_adds_no_second_administrator(): void
    {
        $this->artisan('cooltek:install', ['--name' => 'Ana Cruz', '--number' => '09171234567'])->assertSuccessful();

        $cleaning = ServiceType::where('type_name', 'Cleaning')->sole();
        $cleaning->update(['description' => 'Changed by the admin', 'status' => 'inactive']);
        $areas = ServiceArea::count();

        $this->artisan('cooltek:install', ['--name' => 'Someone Else', '--number' => '09179999999'])
            ->expectsOutputToContain('An administrator already exists')
            ->assertSuccessful();

        $cleaning->refresh();
        $this->assertSame('Changed by the admin', $cleaning->description);
        $this->assertSame('inactive', $cleaning->status->value);
        $this->assertSame($areas, ServiceArea::count());
        $this->assertSame(1, User::count());
    }

    public function test_a_wrong_mobile_number_creates_no_account(): void
    {
        $this->artisan('cooltek:install', ['--name' => 'Ana Cruz', '--number' => '12345'])
            ->expectsOutputToContain('09XXXXXXXXX')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }
}
