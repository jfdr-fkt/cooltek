<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\WarrantyType;
use App\Models\AcUnit;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\DayStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Admin decisions (S5, S6), the technician's job flow (S9, S10) and warranties (F6). */
class BookingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $tech;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
        $this->admin = User::factory()->admin()->create();
        $this->tech = User::factory()->create();
    }

    public function test_admin_confirms_and_assigns_a_request(): void
    {
        $booking = Booking::factory()->create();
        $day = CarbonImmutable::tomorrow()->format('Y-m-d');

        $this->actingAs($this->admin)
            ->post(route('admin.bookings.confirm', $booking), [
                'scheduled_date' => $day,
                'scheduled_time' => '09:30',
                'technician_id' => $this->tech->user_id,
            ])->assertSessionHasNoErrors();

        $booking->refresh();
        $this->assertSame(BookingStatus::Scheduled, $booking->status);
        $this->assertSame($day, $booking->scheduled_date->format('Y-m-d'));
        $this->assertSame('09:30', $booking->scheduled_time);
        $this->assertSame($this->admin->user_id, $booking->confirmed_by);
        $this->assertTrue($booking->isAssignedTo($this->tech));
    }

    public function test_confirming_on_a_full_day_needs_accept_anyway(): void
    {
        $day = CarbonImmutable::tomorrow();
        Booking::factory()->count(5)->scheduledOn($day)->create();
        $booking = Booking::factory()->create();

        $this->actingAs($this->admin)
            ->post(route('admin.bookings.confirm', $booking), ['scheduled_date' => $day->format('Y-m-d'), 'scheduled_time' => '13:00'])
            ->assertSessionHasErrors('override');
        $this->assertSame(BookingStatus::Pending, $booking->fresh()->status);

        $this->post(route('admin.bookings.confirm', $booking), ['scheduled_date' => $day->format('Y-m-d'), 'scheduled_time' => '13:00', 'override' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
    }

    public function test_closed_day_override_blocks_public_requests(): void
    {
        $day = CarbonImmutable::tomorrow();
        DayStatus::create(['status_date' => $day, 'status' => 'closed', 'set_by' => $this->admin->user_id]);

        $this->post('/book', [
            'service_type_id' => $this->service('Cleaning')->service_type_id,
            'area_id' => $this->area('Tagum')->area_id,
            'preferred_date' => $day->format('Y-m-d'),
            'units_count' => 1,
            'full_name' => 'Juan Dela Cruz',
            'contact_number' => '09171234567',
            'service_address' => 'Purok 1, Apokon',
            'consent' => '1',
        ] + $this->botTrap())->assertSessionHasErrors('preferred_date');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_invalid_status_change_is_refused(): void
    {
        $booking = Booking::factory()->status(BookingStatus::Completed)->create();

        $this->actingAs($this->admin)
            ->post(route('admin.bookings.decline', $booking), ['reason' => 'Too late'])
            ->assertSessionHas('error');

        $this->assertSame(BookingStatus::Completed, $booking->fresh()->status);
    }

    public function test_technician_starts_and_completes_a_job_and_warranty_starts(): void
    {
        $booking = Booking::factory()
            ->scheduledOn(CarbonImmutable::today(), '09:00', BookingStatus::Scheduled)
            ->assignedTo($this->tech)
            ->create();

        $this->actingAs($this->tech);

        // Completing before starting is refused.
        $this->post(route('tech.jobs.report', $booking), $this->completeReport())->assertSessionHas('error');

        $this->post(route('tech.jobs.start', $booking))->assertRedirect(route('tech.jobs.show', $booking));
        $this->assertSame(BookingStatus::InProgress, $booking->fresh()->status);

        $this->post(route('tech.jobs.report', $booking), $this->completeReport())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('tech.jobs.index'));

        $booking->refresh();
        $this->assertSame(BookingStatus::Completed, $booking->status);
        $this->assertNotNull($booking->unit_id);

        $warranty = $booking->warranties()->where('warranty_type', WarrantyType::ShopService)->sole();
        $this->assertSame(CarbonImmutable::today()->format('Y-m-d'), $warranty->start_date->format('Y-m-d'));
        $this->assertSame(CarbonImmutable::today()->addMonths(3)->format('Y-m-d'), $warranty->end_date->format('Y-m-d'));

        // GCash reference is encrypted at rest.
        $this->assertStringNotContainsString('1234567890', (string) DB::table('job_reports')->value('payment_reference'));
    }

    public function test_gcash_needs_a_reference_and_unit_must_belong_to_the_customer(): void
    {
        $booking = Booking::factory()->scheduledOn(CarbonImmutable::today(), '09:00', BookingStatus::InProgress)
            ->assignedTo($this->tech)->create();
        $strangersUnit = AcUnit::create(['customer_id' => Customer::factory()->create()->customer_id, 'brand' => 'Carrier', 'model' => '1HP']);

        $this->actingAs($this->tech)
            ->post(route('tech.jobs.report', $booking), $this->completeReport(['payment_reference' => '']))
            ->assertSessionHasErrors('payment_reference');

        $this->post(route('tech.jobs.report', $booking), $this->completeReport(['unit_id' => $strangersUnit->unit_id]))
            ->assertSessionHasErrors('unit_id');

        $this->assertSame(BookingStatus::InProgress, $booking->fresh()->status);
    }

    public function test_booking_and_job_screens_render_in_every_stage(): void
    {
        $today = CarbonImmutable::today();
        $stages = [
            Booking::factory()->create(),
            Booking::factory()->status(BookingStatus::Waitlisted)->create(),
            Booking::factory()->scheduledOn($today)->create(),
            Booking::factory()->scheduledOn($today, '10:00', BookingStatus::Scheduled)->assignedTo($this->tech)->create(),
            Booking::factory()->scheduledOn($today, '11:00', BookingStatus::InProgress)->assignedTo($this->tech)->create(),
        ];

        foreach ($stages as $booking) {
            $this->actingAs($this->admin)->get(route('admin.bookings.show', $booking))->assertOk();
        }

        $this->actingAs($this->admin)->get(route('admin.schedule'))->assertOk()->assertSee('Pick a technician');

        $this->actingAs($this->tech);
        $this->get(route('tech.jobs.show', $stages[3]))->assertOk()->assertSee('start job');
        $this->get(route('tech.jobs.show', $stages[4]))->assertOk()->assertSee('Finish job');

        // Finish the job, then the completed screens show the report.
        $this->post(route('tech.jobs.report', $stages[4]), $this->completeReport())->assertSessionHasNoErrors();
        $this->get(route('tech.jobs.show', $stages[4]))->assertOk()->assertSee('Job report');
        $this->actingAs($this->admin)->get(route('admin.bookings.show', $stages[4]))->assertOk()->assertSee('Job report');
    }

    private function completeReport(array $overrides = []): array
    {
        return array_merge([
            'action' => 'complete',
            'brand' => 'Daikin',
            'model' => '1.5HP split',
            'work_done' => 'General cleaning, checked freon',
            'assessed_price' => '1500',
            'payment_method' => 'gcash',
            'amount_paid' => '1500',
            'payment_reference' => '1234567890',
        ], $overrides);
    }
}
