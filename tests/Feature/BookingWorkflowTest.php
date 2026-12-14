<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\WarrantyType;
use App\Models\ActivityLog;
use App\Models\AcUnit;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\DayStatus;
use App\Models\User;
use App\Services\AvailabilityService;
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
                'technician_ids' => [$this->tech->user_id],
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
        $this->travelTo(CarbonImmutable::today()->setTime(9, 0));
        $day = CarbonImmutable::tomorrow();
        $cleaning = $this->service('Cleaning')->service_type_id;
        DayStatus::create(['status_date' => $day, 'status' => 'closed', 'set_by' => $this->admin->user_id]);

        $this->post('/book', [
            'services' => [$cleaning],
            'units' => [$cleaning => 1],
            'area_id' => $this->area('Tagum')->area_id,
            'barangay_id' => $this->barangay('Tagum', 'Apokon')->barangay_id,
            'preferred_date' => $day->format('Y-m-d'),
            'full_name' => 'Juan Dela Cruz',
            'contact_number' => '09171234567',
            'service_address' => 'Purok 1',
            'consent' => '1',
        ] + $this->botTrap())->assertSessionHasErrors('preferred_date');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_admin_sends_a_crew_and_each_member_can_work_the_job(): void
    {
        $second = User::factory()->create();
        $other = User::factory()->create();
        $booking = Booking::factory()->create();

        $this->actingAs($this->admin)
            ->post(route('admin.bookings.confirm', $booking), [
                'scheduled_date' => CarbonImmutable::today()->format('Y-m-d'),
                'scheduled_time' => '09:30',
                'technician_ids' => [$this->tech->user_id, $second->user_id],
            ])->assertSessionHasNoErrors();

        $booking->refresh();
        $this->assertSame(BookingStatus::Scheduled, $booking->status);
        $this->assertEqualsCanonicalizing([$this->tech->user_id, $second->user_id], $booking->technicians->pluck('user_id')->all());

        foreach ([$this->tech, $second] as $member) {
            $this->actingAs($member)->get(route('tech.jobs.index'))->assertOk()->assertSee($booking->customer->full_name);
            $this->get(route('tech.jobs.show', $booking))->assertOk()->assertSee('start job');
        }

        $this->actingAs($other)->get(route('tech.jobs.show', $booking))->assertForbidden();
        $this->post(route('tech.jobs.start', $booking))->assertForbidden();

        $this->actingAs($second)->post(route('tech.jobs.start', $booking))->assertRedirect(route('tech.jobs.show', $booking));
        $this->assertSame(BookingStatus::InProgress, $booking->fresh()->status);
    }

    public function test_changing_the_crew_keeps_when_each_member_was_assigned(): void
    {
        $second = User::factory()->create();
        $booking = Booking::factory()->scheduledOn(CarbonImmutable::tomorrow())->create();

        $this->actingAs($this->admin)
            ->post(route('admin.bookings.assign', $booking), ['technician_ids' => [$this->tech->user_id]])
            ->assertSessionHasNoErrors();
        $firstAssigned = $booking->technicians()->sole()->pivot->assigned_at;

        $this->travel(2)->hours();
        $this->post(route('admin.bookings.assign', $booking), ['technician_ids' => [$this->tech->user_id, $second->user_id]])
            ->assertSessionHasNoErrors();

        $crew = $booking->fresh()->technicians->keyBy('user_id');
        $this->assertSame(BookingStatus::Scheduled, $booking->fresh()->status);
        $this->assertEquals($firstAssigned, $crew[$this->tech->user_id]->pivot->assigned_at);
        $this->assertNotEquals($firstAssigned, $crew[$second->user_id]->pivot->assigned_at);

        // Taking one off the crew leaves the other.
        $this->post(route('admin.bookings.assign', $booking), ['technician_ids' => [$second->user_id]])->assertSessionHasNoErrors();
        $this->assertSame([$second->user_id], $booking->fresh()->technicians->pluck('user_id')->all());
    }

    public function test_a_crew_needs_someone_and_only_active_staff(): void
    {
        $booking = Booking::factory()->scheduledOn(CarbonImmutable::tomorrow())->create();
        $inactive = User::factory()->create(['status' => 'inactive']);

        $this->actingAs($this->admin)->post(route('admin.bookings.assign', $booking), [])
            ->assertSessionHasErrors(['technician_ids' => 'Pick at least one technician.']);
        $this->post(route('admin.bookings.assign', $booking), ['technician_ids' => [$this->tech->user_id, $inactive->user_id]])
            ->assertSessionHasErrors('technician_ids.1');

        $this->assertSame(0, $booking->technicians()->count());
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
    }

    public function test_confirming_a_technician_who_has_a_job_close_to_that_time_needs_accept_anyway(): void
    {
        $day = CarbonImmutable::tomorrow();
        $this->tech->update(['full_name' => 'Jose Reyes']);
        $morning = Booking::factory()->scheduledOn($day, '09:00', BookingStatus::Scheduled)->assignedTo($this->tech)->create();
        Booking::factory()->scheduledOn($day, '10:00', BookingStatus::Cancelled)->assignedTo($this->tech)->create();
        $booking = Booking::factory()->create();
        $form = ['scheduled_date' => $day->format('Y-m-d'), 'scheduled_time' => '10:30', 'technician_ids' => [$this->tech->user_id]];

        $this->actingAs($this->admin)->post(route('admin.bookings.confirm', $booking), $form)
            ->assertSessionHasErrors(['override' => "Jose Reyes already has a job at 9:00 AM that day ({$morning->reference_code}). Tick \"Accept anyway\" if they can do both."]);
        $this->assertSame(BookingStatus::Pending, $booking->fresh()->status);

        $this->post(route('admin.bookings.confirm', $booking), $form + ['override' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($booking->fresh()->isAssignedTo($this->tech));
        $this->assertTrue(json_decode(ActivityLog::where('action', 'booking.confirmed')->sole()->new_value, true)['accepted_with_crew_clash']);

        // Two hours apart is not a clash, and neither is a cancelled job.
        $afternoon = Booking::factory()->create();
        $this->post(route('admin.bookings.confirm', $afternoon), ['scheduled_time' => '12:30'] + $form)->assertSessionHasNoErrors();
    }

    public function test_moving_a_job_or_adding_a_technician_onto_their_other_job_needs_anyway(): void
    {
        $day = CarbonImmutable::tomorrow();
        $morning = Booking::factory()->scheduledOn($day, '09:00', BookingStatus::Scheduled)->assignedTo($this->tech)->create();
        $afternoon = Booking::factory()->scheduledOn($day, '14:00', BookingStatus::Scheduled)->assignedTo($this->tech)->create();
        $unassigned = Booking::factory()->scheduledOn($day, '09:30')->create();

        $this->actingAs($this->admin)
            ->post(route('admin.bookings.reschedule', $afternoon), ['scheduled_date' => $day->format('Y-m-d'), 'scheduled_time' => '09:30'])
            ->assertSessionHasErrors(['override' => "{$this->tech->full_name} already has a job at 9:00 AM that day ({$morning->reference_code}). Tick \"Move it anyway\" if they can do both."]);
        $this->assertSame('14:00', $afternoon->fresh()->scheduled_time);

        // Assigning from the schedule list: the booking's own page explains it and offers "Assign anyway".
        $this->from(route('admin.schedule'))
            ->post(route('admin.bookings.assign', $unassigned), ['technician_ids' => [$this->tech->user_id]])
            ->assertRedirect(route('admin.bookings.show', $unassigned))
            ->assertSessionHasErrors('crew_clash');
        $this->assertSame(0, $unassigned->technicians()->count());
        $this->from(route('admin.schedule'))->followingRedirects()
            ->post(route('admin.bookings.assign', $unassigned), ['technician_ids' => [$this->tech->user_id]])
            ->assertSee('Assign anyway')
            ->assertSee($morning->reference_code);

        $this->post(route('admin.bookings.assign', $unassigned), ['technician_ids' => [$this->tech->user_id], 'override' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($unassigned->fresh()->isAssignedTo($this->tech));
    }

    public function test_a_visit_with_several_services_counts_in_each_of_them(): void
    {
        $day = CarbonImmutable::tomorrow();
        $cleaning = $this->service('Cleaning');
        $installation = $this->service('Installation');
        Booking::factory()->scheduledOn($day)->withServices([$cleaning->service_type_id => 2, $installation->service_type_id => 3])->create();

        $days = app(AvailabilityService::class)->daysFor(collect([$cleaning, $installation]), $day);

        // Cleaning counts houses (1 visit), installation counts units (3).
        $this->assertSame(1, $days[$cleaning->service_type_id]['load']);
        $this->assertSame(3, $days[$installation->service_type_id]['load']);

        // A request with installation needs "Accept anyway" once installation is full, even if cleaning is not.
        Booking::factory()->scheduledOn($day)->withServices([$installation->service_type_id => 2])->create();
        $request = Booking::factory()->withServices([$cleaning->service_type_id => 1, $installation->service_type_id => 1])->create();

        $this->actingAs($this->admin)
            ->post(route('admin.bookings.confirm', $request), ['scheduled_date' => $day->format('Y-m-d'), 'scheduled_time' => '13:00'])
            ->assertSessionHasErrors('override');
    }

    public function test_a_cancel_names_the_longest_waiting_request_that_shares_a_service(): void
    {
        $cleaning = $this->service('Cleaning')->service_type_id;
        $repair = $this->service('Repair / Troubleshooting')->service_type_id;
        $installation = $this->service('Installation')->service_type_id;

        $booking = Booking::factory()->scheduledOn(CarbonImmutable::tomorrow())->withServices([$cleaning => 1])->create();
        Booking::factory()->status(BookingStatus::Waitlisted)->withServices([$installation => 1])->create();
        $sharesCleaning = Booking::factory()->status(BookingStatus::Waitlisted)->withServices([$repair => 1, $cleaning => 2])->create();

        $this->actingAs($this->admin)
            ->post(route('admin.bookings.cancel', $booking), ['reason' => 'Customer called'])
            ->assertSessionHas('status', "{$booking->reference_code} cancelled. No fee applies. Next on the waiting list: {$sharesCleaning->reference_code}.");
    }

    public function test_staff_can_book_from_today_up_to_two_weeks_ahead(): void
    {
        $this->travelTo(CarbonImmutable::today()->setTime(18, 0));
        $cleaning = $this->service('Cleaning')->service_type_id;
        $form = fn (CarbonImmutable $day): array => [
            'source' => 'call',
            'services' => [$cleaning],
            'units' => [$cleaning => 1],
            'area_id' => $this->area('Panabo')->area_id,
            'barangay_id' => $this->barangay('Panabo', 'Gredu (Pob.)')->barangay_id,
            'preferred_date' => $day->format('Y-m-d'),
            'full_name' => 'Pedro Penduko',
            'contact_number' => '09181234567',
            'service_address' => 'Purok 5',
            'consent_verbal' => '1',
        ];

        $this->actingAs($this->admin)->post(route('admin.bookings.store'), $form(CarbonImmutable::today()->addDays(15)))
            ->assertSessionHasErrors('preferred_date');

        // After 5 PM too: staff know the day's plan, so today and tomorrow stay open for them.
        $this->post(route('admin.bookings.store'), $form(CarbonImmutable::today()))->assertSessionHasNoErrors();
        $this->assertSame('Purok 5, Gredu (Pob.), Panabo City, Davao del Norte', Booking::sole()->fullAddress());
    }

    public function test_staff_can_pin_a_booking_and_the_job_pages_lead_to_the_pin(): void
    {
        $cleaning = $this->service('Cleaning')->service_type_id;

        $this->actingAs($this->admin)->get(route('admin.bookings.create'))->assertOk()->assertSee('data-pin-paste', false);
        $this->post(route('admin.bookings.store'), [
            'source' => 'messenger',
            'services' => [$cleaning],
            'units' => [$cleaning => 1],
            'area_id' => $this->area('Tagum')->area_id,
            'barangay_id' => $this->barangay('Tagum', 'Apokon')->barangay_id,
            'preferred_date' => CarbonImmutable::today()->format('Y-m-d'),
            'full_name' => 'Pedro Penduko',
            'contact_number' => '09181234567',
            'service_address' => 'Purok 5',
            'pin_lat' => '7.447812',
            'pin_lng' => '125.807713',
            'consent_verbal' => '1',
        ])->assertSessionHasNoErrors();

        $pinned = Booking::sole();
        $pinned->forceFill(['status' => BookingStatus::Scheduled, 'scheduled_date' => CarbonImmutable::today(), 'scheduled_time' => '09:00'])->save();
        $pinned->technicians()->attach($this->tech->user_id, ['assigned_at' => now()]);
        $unpinned = Booking::factory()->scheduledOn(CarbonImmutable::today(), '13:00', BookingStatus::Scheduled)->assignedTo($this->tech)->create();

        $this->get(route('admin.bookings.show', $pinned))
            ->assertSee('https://www.google.com/maps/search/?api=1&amp;query=7.447812,125.807713', false)
            ->assertSee('Pinned on the map');

        $this->actingAs($this->tech);
        $this->get(route('tech.jobs.show', $pinned))
            ->assertSee('https://www.google.com/maps/dir/?api=1&amp;destination=7.447812,125.807713', false)
            ->assertSee('Pinned on the map');
        // Without a pin, Google Maps searches for the typed address, as before.
        $this->get(route('tech.jobs.show', $unpinned))
            ->assertSee(e('https://www.google.com/maps/search/?api=1&query='.urlencode($unpinned->mapsQuery())), false)
            ->assertDontSee('Pinned on the map');
    }

    public function test_admin_can_set_move_and_remove_the_pin_of_a_booking(): void
    {
        $booking = Booking::factory()->create();

        $this->actingAs($this->admin)->get(route('admin.bookings.show', $booking))->assertOk()->assertSee('Set map pin');

        $this->post(route('admin.bookings.pin', $booking), ['pin_lat' => '7.447812', 'pin_lng' => '125.807713'])
            ->assertRedirect(route('admin.bookings.show', $booking));
        $this->assertSame('7.447812,125.807713', $booking->fresh()->pin()->toStored());
        $this->get(route('admin.bookings.show', $booking))->assertSee('Change map pin')->assertSee('Pinned on the map');

        $this->post(route('admin.bookings.pin', $booking), ['pin_lat' => '35.6812', 'pin_lng' => '139.7671'])->assertSessionHasErrors(['pin_lat', 'pin_lng']);
        $this->assertSame('7.447812,125.807713', $booking->fresh()->pin()->toStored());

        $this->post(route('admin.bookings.pin', $booking), ['pin_lat' => '', 'pin_lng' => ''])->assertSessionHasNoErrors();
        $this->assertNull($booking->fresh()->pin());

        // The log says the pin changed, never where it is.
        $logged = ActivityLog::where('action', 'booking.pin_changed')->get();
        $this->assertCount(2, $logged);
        $this->assertStringNotContainsString('7.447', $logged->toJson());
    }

    public function test_only_admins_set_a_pin_and_only_on_open_bookings(): void
    {
        $booking = Booking::factory()->scheduledOn(CarbonImmutable::today(), '10:00', BookingStatus::Scheduled)->assignedTo($this->tech)->create();
        $pin = ['pin_lat' => '7.447812', 'pin_lng' => '125.807713'];

        $this->actingAs($this->tech)->post(route('admin.bookings.pin', $booking), $pin)->assertForbidden();

        $closed = Booking::factory()->status(BookingStatus::Completed)->create();
        $this->actingAs($this->admin)->get(route('admin.bookings.show', $closed))->assertDontSee('Set map pin');
        $this->post(route('admin.bookings.pin', $closed), $pin)->assertSessionHas('error');

        $this->assertNull($booking->fresh()->pin());
        $this->assertNull($closed->fresh()->pin());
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

        $this->actingAs($this->admin)->get(route('admin.schedule'))->assertOk()->assertSee('Tick one or more');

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
