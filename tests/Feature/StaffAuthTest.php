<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** S4 Staff Login, lockout, forced password change, inactive accounts. */
class StaffAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_passwords_are_hashed(): void
    {
        $user = User::factory()->create();

        $stored = DB::table('users')->where('user_id', $user->user_id)->value('password_hash');
        $this->assertNotSame('password-1234', $stored);
        $this->assertTrue(Hash::check('password-1234', $stored));
    }

    public function test_admin_logs_in_to_today_and_technician_to_jobs(): void
    {
        $admin = User::factory()->admin()->create(['contact_number' => '09170000001']);
        $tech = User::factory()->create(['contact_number' => '09170000002']);

        $this->post('/staff/login', ['contact_number' => '0917 000 0001', 'password' => 'password-1234'])
            ->assertRedirect(route('admin.today'));
        $this->assertAuthenticatedAs($admin);

        $this->post('/staff/logout');
        $this->assertGuest();

        $this->post('/staff/login', ['contact_number' => '09170000002', 'password' => 'password-1234'])
            ->assertRedirect(route('tech.jobs.index'));
        $this->assertAuthenticatedAs($tech);
    }

    public function test_wrong_password_and_unknown_number_give_the_same_error(): void
    {
        User::factory()->create(['contact_number' => '09170000001']);

        $this->post('/staff/login', ['contact_number' => '09170000001', 'password' => 'nope-nope-1'])
            ->assertSessionHasErrors(['contact_number' => trans('auth.failed')]);

        $this->post('/staff/login', ['contact_number' => '09179999999', 'password' => 'nope-nope-1'])
            ->assertSessionHasErrors(['contact_number' => trans('auth.failed')]);

        $this->assertGuest();
    }

    public function test_account_is_locked_after_five_wrong_passwords(): void
    {
        User::factory()->create(['contact_number' => '09170000001']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/staff/login', ['contact_number' => '09170000001', 'password' => 'wrong-pass-1']);
        }

        // Even the correct password is refused during the lockout.
        $this->post('/staff/login', ['contact_number' => '09170000001', 'password' => 'password-1234'])
            ->assertSessionHasErrors('contact_number');
        $this->assertGuest();
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.lockout']);
    }

    public function test_inactive_account_cannot_log_in(): void
    {
        User::factory()->inactive()->create(['contact_number' => '09170000001']);

        $this->post('/staff/login', ['contact_number' => '09170000001', 'password' => 'password-1234'])
            ->assertSessionHasErrors('contact_number');
        $this->assertGuest();
    }

    public function test_deactivated_user_is_logged_out_on_next_request(): void
    {
        $tech = User::factory()->create();
        $this->actingAs($tech);

        $tech->forceFill(['status' => 'inactive'])->save();

        $this->get(route('tech.jobs.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_new_account_must_change_password_first(): void
    {
        $admin = User::factory()->admin()->mustChangePassword()->create();

        $this->actingAs($admin)->get(route('admin.today'))->assertRedirect(route('password.edit'));
        $this->get(route('password.edit'))->assertOk();

        $this->put(route('password.update'), [
            'current_password' => 'password-1234',
            'password' => 'new-strong-pass-2026',
            'password_confirmation' => 'new-strong-pass-2026',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($admin->fresh()->must_change_password);
        $this->assertTrue(Hash::check('new-strong-pass-2026', $admin->fresh()->password_hash));
        $this->get(route('admin.today'))->assertOk();
    }

    public function test_weak_new_password_is_rejected(): void
    {
        $admin = User::factory()->admin()->mustChangePassword()->create();

        $this->actingAs($admin)->put(route('password.update'), [
            'current_password' => 'password-1234',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');

        $this->assertTrue($admin->fresh()->must_change_password);
    }

    public function test_console_reset_gives_a_working_temporary_password_and_ends_sessions(): void
    {
        $admin = User::factory()->admin()->create(['contact_number' => '09170000001']);
        DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $admin->user_id, 'payload' => '', 'last_activity' => time()]);

        $this->artisan('cooltek:reset-password', ['number' => '0917 000 0001'])->assertSuccessful();

        $admin->refresh();
        $this->assertTrue($admin->must_change_password);
        $this->assertFalse(Hash::check('password-1234', $admin->password_hash));
        $this->assertDatabaseMissing('sessions', ['id' => 'old-session']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'staff.password_reset_console', 'record_id' => $admin->user_id]);

        $this->artisan('cooltek:reset-password', ['number' => '09179999999'])->assertFailed();
        $this->artisan('cooltek:reset-password')->assertFailed();
    }

    public function test_staff_pages_are_not_cached(): void
    {
        $cacheControl = $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.today'))
            ->assertOk()
            ->headers->get('Cache-Control');

        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);
    }
}
