<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Server-side authorization: roles and record-level access (technicians see only their jobs). */
class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $booking = Booking::factory()->create();

        $this->get(route('admin.today'))->assertRedirect(route('login'));
        $this->get(route('admin.bookings.show', $booking))->assertRedirect(route('login'));
        $this->get(route('tech.jobs.index'))->assertRedirect(route('login'));
        $this->post(route('admin.bookings.confirm', $booking))->assertRedirect(route('login'));
    }

    public function test_technician_cannot_open_admin_pages(): void
    {
        $tech = User::factory()->create();
        $booking = Booking::factory()->create();

        $this->actingAs($tech);

        foreach (['admin.today', 'admin.requests.index', 'admin.schedule', 'admin.settings', 'admin.staff.index', 'admin.activity', 'admin.data-requests.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }

        $this->post(route('admin.bookings.confirm', $booking), [
            'scheduled_date' => CarbonImmutable::tomorrow()->format('Y-m-d'),
            'scheduled_time' => '09:00',
        ])->assertForbidden();

        $this->post(route('admin.staff.store'), ['full_name' => 'Evil', 'contact_number' => '09171112222', 'role' => 'admin'])
            ->assertForbidden();

        $this->assertSame(BookingStatus::Pending, $booking->fresh()->status);
        $this->assertDatabaseMissing('users', ['full_name' => 'Evil']);
    }

    public function test_technician_sees_own_job_but_gets_403_on_another_technicians_job(): void
    {
        $day = CarbonImmutable::today();
        $mine = User::factory()->create();
        $other = User::factory()->create();

        $myJob = Booking::factory()->scheduledOn($day, '09:00', BookingStatus::Scheduled)->assignedTo($mine)->create();
        $theirJob = Booking::factory()->scheduledOn($day, '10:00', BookingStatus::Scheduled)->assignedTo($other)->create();

        $this->actingAs($mine);

        $this->get(route('tech.jobs.index'))
            ->assertOk()
            ->assertSee(route('tech.jobs.show', $myJob), false)
            ->assertDontSee(route('tech.jobs.show', $theirJob), false);

        $this->get(route('tech.jobs.show', $myJob))->assertOk();
        $this->get(route('tech.jobs.show', $theirJob))->assertForbidden();
        $this->post(route('tech.jobs.start', $theirJob))->assertForbidden();
        $this->post(route('tech.jobs.cancel', $theirJob), ['reason' => 'x'])->assertForbidden();
        $this->post(route('tech.jobs.report', $theirJob), ['action' => 'draft'])->assertForbidden();

        $this->assertSame(BookingStatus::Scheduled, $theirJob->fresh()->status);
    }

    public function test_admin_can_view_but_not_work_on_unassigned_job(): void
    {
        $admin = User::factory()->admin()->create();
        $job = Booking::factory()->scheduledOn(CarbonImmutable::today(), '09:00', BookingStatus::Scheduled)
            ->assignedTo(User::factory()->create())->create();

        $this->actingAs($admin);
        $this->get(route('tech.jobs.show', $job))->assertOk();
        $this->post(route('tech.jobs.start', $job))->assertForbidden();
    }

    public function test_more_page_shows_admin_links_only_to_admins(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('menu'))
            ->assertOk()
            ->assertSee(route('password.edit'), false)
            ->assertDontSee(route('admin.staff.index'), false);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('menu'))
            ->assertOk()
            ->assertSee(route('admin.staff.index'), false);

        auth()->logout();
        $this->get(route('menu'))->assertRedirect(route('login'));
    }

    public function test_requests_tab_shows_the_number_of_new_requests(): void
    {
        Booking::factory()->count(3)->create();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.today'))
            ->assertOk()
            ->assertSee('(3 new)');
    }

    public function test_admin_can_open_every_admin_page(): void
    {
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::factory()->admin()->create());

        foreach (['admin.today', 'admin.requests.index', 'admin.schedule', 'admin.settings', 'admin.staff.index', 'admin.activity', 'admin.data-requests.index', 'admin.bookings.create'] as $route) {
            $this->get(route($route))->assertOk();
        }

        $this->get(route('admin.bookings.show', Booking::first()))->assertOk();
    }
}
