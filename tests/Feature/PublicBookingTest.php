<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\RecordStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\ServiceArea;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** S1 Request a Booking / S2 Request Received (F1, F2) and the public form guardrails. */
class PublicBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
        // Mornings, before the 5 PM cut-off, so "tomorrow" is open whatever time the tests run.
        $this->travelTo(CarbonImmutable::today()->setTime(9, 0));
    }

    private function validForm(array $overrides = []): array
    {
        $cleaning = $this->service('Cleaning')->service_type_id;

        return array_merge([
            'services' => [$cleaning],
            'units' => [$cleaning => 2],
            'area_id' => $this->area('Tagum')->area_id,
            'barangay_id' => $this->barangay('Tagum', 'Visayan Village')->barangay_id,
            'preferred_date' => CarbonImmutable::tomorrow()->format('Y-m-d'),
            'full_name' => 'Maria Santos',
            'contact_number' => '0917 123 4567',
            'service_address' => 'Purok 3, near the chapel',
            'problem_description' => 'Weak airflow',
            'consent' => '1',
        ], $this->botTrap(), $overrides);
    }

    public function test_booking_page_loads_with_day_strip_and_consent(): void
    {
        $this->get(route('booking.create'))
            ->assertOk()
            ->assertSee('id="availability-data"', false)
            ->assertSee('name="consent"', false)
            ->assertSee(route('legal.privacy'), false);
    }

    public function test_wizard_opens_on_the_first_step_with_an_error(): void
    {
        $this->get(route('booking.create'))
            ->assertSee('class="space-y-7 is-active" aria-labelledby="step-what"', false)
            ->assertSee('Step 1 of 3');

        $this->from(route('booking.create'))
            ->followingRedirects()
            ->post('/book', $this->validForm(['preferred_date' => '', 'full_name' => '']))
            ->assertSee('class="mt-10 space-y-4 is-active" aria-labelledby="step-when"', false)
            ->assertDontSee('class="space-y-7 is-active"', false)
            ->assertDontSee('class="mt-10 space-y-5 is-active"', false)
            ->assertSee('Step 2 of 3');
    }

    public function test_customer_can_request_a_booking(): void
    {
        $this->post('/book', $this->validForm())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('booking.received'));

        $booking = Booking::sole();
        $this->assertSame(BookingStatus::Pending, $booking->status);
        $this->assertMatchesRegularExpression('/^CT-[2-9A-HJ-NP-Z]{6}$/', $booking->reference_code);
        $this->assertSame('09171234567', $booking->customer->contact_number);

        $this->get(route('booking.received'))->assertOk()->assertSee($booking->reference_code);
        $this->assertDatabaseHas('activity_logs', ['action' => 'booking.requested', 'record_id' => $booking->booking_id]);
    }

    public function test_the_saved_picture_of_a_request_leaves_out_personal_details(): void
    {
        $this->post('/book', $this->validForm())->assertRedirect(route('booking.received'));

        $page = $this->get(route('booking.received'))->assertOk()->assertSee('data-save-picture="booking-picture"', false);
        $this->assertSame(1, preg_match('#<script type="application/json" id="booking-picture">(.+?)</script>#s', $page->getContent(), $match));
        $picture = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(Booking::sole()->reference_code, $picture['code']);
        $this->assertSame(['Service', ['Cleaning · 2 units']], $picture['rows'][0]);
        $this->assertStringNotContainsString('Maria Santos', $match[1]);
        $this->assertStringNotContainsString('0917', $match[1]);
        $this->assertStringNotContainsString('Purok 3', $match[1]);
    }

    public function test_personal_data_is_encrypted_at_rest(): void
    {
        $this->post('/book', $this->validForm())->assertRedirect(route('booking.received'));

        $customerRow = DB::table('customers')->first();
        $bookingRow = DB::table('bookings')->first();

        $this->assertStringNotContainsString('09171234567', $customerRow->contact_number);
        $this->assertStringNotContainsString('Purok', $customerRow->address);
        $this->assertStringNotContainsString('Purok', $bookingRow->service_address);
        $this->assertSame(PhoneNumber::hash('09171234567'), $customerRow->contact_hash);
    }

    public function test_customer_can_pin_the_house_on_the_map(): void
    {
        $this->get(route('booking.create'))->assertOk()->assertSee('data-pin-picker', false)->assertSee('name="pin_lat"', false);

        $this->post('/book', $this->validForm(['pin_lat' => '7.4478123', 'pin_lng' => '125.8077129']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('booking.received'));

        $pin = Booking::sole()->pin();
        $this->assertSame(7.447812, $pin->latitude);
        $this->assertSame(125.807713, $pin->longitude);
        // Encrypted at rest, like the address.
        $this->assertStringNotContainsString('7.4478', DB::table('bookings')->value('location_pin'));
    }

    public function test_map_pin_is_optional_but_must_be_whole_and_in_the_philippines(): void
    {
        $this->post('/book', $this->validForm(['pin_lat' => '7.4478']))->assertSessionHasErrors('pin_lng');
        $this->post('/book', $this->validForm(['pin_lat' => '35.6812', 'pin_lng' => '139.7671']))->assertSessionHasErrors(['pin_lat', 'pin_lng']);
        $this->post('/book', $this->validForm(['pin_lat' => 'here', 'pin_lng' => '125.8077']))->assertSessionHasErrors('pin_lat');
        $this->assertDatabaseCount('bookings', 0);

        // A pin problem reopens the wizard on step 3, where the map is.
        $this->from(route('booking.create'))->followingRedirects()
            ->post('/book', $this->validForm(['pin_lat' => '7.4478']))
            ->assertSee('class="mt-10 space-y-5 is-active" aria-labelledby="step-who"', false);

        $this->post('/book', $this->validForm(['pin_lat' => '', 'pin_lng' => '']))->assertSessionHasNoErrors();
        $this->assertNull(Booking::sole()->pin());
    }

    public function test_request_for_a_full_day_is_waitlisted(): void
    {
        $day = CarbonImmutable::tomorrow();
        Booking::factory()->count(5)->scheduledOn($day)->create();

        $this->post('/book', $this->validForm(['contact_number' => '09998887777']))
            ->assertRedirect(route('booking.received'));

        $this->assertSame(BookingStatus::Waitlisted, Booking::latest('booking_id')->first()->status);
    }

    public function test_field_tampering_is_ignored(): void
    {
        $this->post('/book', $this->validForm([
            'status' => 'completed',
            'reference_code' => 'CT-HACKED',
            'confirmed_by' => 1,
            'scheduled_date' => CarbonImmutable::tomorrow()->format('Y-m-d'),
            'customer_id' => 999,
        ]))->assertRedirect(route('booking.received'));

        $booking = Booking::sole();
        $this->assertSame(BookingStatus::Pending, $booking->status);
        $this->assertNotSame('CT-HACKED', $booking->reference_code);
        $this->assertNull($booking->confirmed_by);
        $this->assertNull($booking->scheduled_date);
    }

    public function test_returning_customer_details_are_not_overwritten(): void
    {
        $existing = Customer::factory()->create(['full_name' => 'Original Name', 'contact_number' => '09171234567']);

        $this->post('/book', $this->validForm(['full_name' => 'Someone Else']))->assertRedirect(route('booking.received'));

        $this->assertSame('Original Name', $existing->fresh()->full_name);
        $this->assertSame($existing->customer_id, Booking::sole()->customer_id);
    }

    public function test_honeypot_rejects_bots(): void
    {
        $this->post('/book', $this->validForm($this->botTrap(10, 'http://spam.example')))
            ->assertSessionHasErrors('form');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_forms_sent_too_fast_or_without_timestamp_are_rejected(): void
    {
        $this->post('/book', $this->validForm($this->botTrap(1)))->assertSessionHasErrors('form');
        $this->post('/book', $this->validForm(['_started' => 'not-encrypted']))->assertSessionHasErrors('form');
        $this->post('/book', $this->validForm($this->botTrap(3 * 60 * 60)))->assertSessionHasErrors('form');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_cleaning_outside_coverage_is_rejected_but_installation_is_accepted(): void
    {
        // An installation-only place the admin added in Settings (no barangay list).
        $other = ServiceArea::create(['area_name' => 'Carmen', 'servicing_covered' => false, 'status' => 'active'])->area_id;

        $cleaning = $this->service('Cleaning')->service_type_id;
        $installation = $this->service('Installation')->service_type_id;
        $outside = ['area_id' => $other, 'barangay_id' => null, 'service_address' => 'Lot 2, Sample Street, Carmen, Davao del Norte'];

        $this->post('/book', $this->validForm($outside))->assertSessionHasErrors('area_id');

        // Adding installation does not make cleaning possible there.
        $this->post('/book', $this->validForm($outside + [
            'services' => [$cleaning, $installation],
            'units' => [$cleaning => 1, $installation => 1],
        ]))->assertSessionHasErrors('area_id');
        $this->assertDatabaseCount('bookings', 0);

        $this->post('/book', $this->validForm($outside + [
            'services' => [$installation],
            'units' => [$installation => 1],
        ]))->assertRedirect(route('booking.received'));
        $this->assertDatabaseCount('bookings', 1);
        $this->assertSame('Lot 2, Sample Street, Carmen, Davao del Norte', Booking::sole()->fullAddress());
    }

    public function test_consent_is_required(): void
    {
        $this->post('/book', $this->validForm(['consent' => null]))->assertSessionHasErrors('consent');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_input_is_validated(): void
    {
        $cleaning = $this->service('Cleaning')->service_type_id;

        $this->post('/book', $this->validForm([
            'contact_number' => '12345',
            'full_name' => '<script>alert(1)</script>',
            'preferred_date' => CarbonImmutable::today()->format('Y-m-d'),
            'units' => [$cleaning => 999],
        ]))->assertSessionHasErrors(['contact_number', 'full_name', 'preferred_date', 'units.'.$cleaning]);

        $this->post('/book', $this->validForm([
            'preferred_date' => CarbonImmutable::today()->addDays(60)->format('Y-m-d'),
        ]))->assertSessionHasErrors('preferred_date');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_requests_for_tomorrow_close_at_5_pm(): void
    {
        $tomorrow = CarbonImmutable::tomorrow()->format('Y-m-d');

        $this->travelTo(CarbonImmutable::today()->setTime(16, 59));
        $this->post('/book', $this->validForm(['preferred_date' => $tomorrow]))->assertRedirect(route('booking.received'));

        $this->travelTo(CarbonImmutable::today()->setTime(17, 0));
        $this->post('/book', $this->validForm(['preferred_date' => $tomorrow, 'contact_number' => '09998887777']))
            ->assertSessionHasErrors(['preferred_date' => 'Requests for tomorrow close at 5 PM. Please pick a day from '.CarbonImmutable::today()->addDays(2)->format('D, M j').' onward.']);

        $this->post('/book', $this->validForm(['preferred_date' => CarbonImmutable::today()->addDays(2)->format('Y-m-d'), 'contact_number' => '09998887777']))
            ->assertRedirect(route('booking.received'));
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_bookings_go_up_to_two_weeks_ahead(): void
    {
        $this->post('/book', $this->validForm(['preferred_date' => CarbonImmutable::today()->addDays(15)->format('Y-m-d')]))
            ->assertSessionHasErrors('preferred_date');

        $this->post('/book', $this->validForm(['preferred_date' => CarbonImmutable::today()->addDays(14)->format('Y-m-d')]))
            ->assertRedirect(route('booking.received'));
    }

    public function test_day_strip_starts_after_the_cut_off_and_ends_two_weeks_ahead(): void
    {
        $firstAndLast = fn (array $calendar): array => [reset($calendar)[0]['date'], last(reset($calendar))['date']];

        $this->get(route('booking.create'))->assertViewHas('calendar', fn (array $calendar): bool => $firstAndLast($calendar) === [
            CarbonImmutable::tomorrow()->format('Y-m-d'),
            CarbonImmutable::today()->addDays(14)->format('Y-m-d'),
        ]);

        $this->travelTo(CarbonImmutable::today()->setTime(17, 30));
        $this->get(route('booking.create'))->assertViewHas('calendar', fn (array $calendar): bool => $firstAndLast($calendar) === [
            CarbonImmutable::today()->addDays(2)->format('Y-m-d'),
            CarbonImmutable::today()->addDays(14)->format('Y-m-d'),
        ]);
    }

    public function test_barangay_must_be_in_the_chosen_town(): void
    {
        // Mabini picked, but a barangay of Tagum sent: refused.
        $this->post('/book', $this->validForm(['area_id' => $this->area('Mabini')->area_id]))
            ->assertSessionHasErrors(['barangay_id' => 'Pick a barangay of the town you chose.']);

        $this->post('/book', $this->validForm(['barangay_id' => null]))
            ->assertSessionHasErrors(['barangay_id' => 'Pick your barangay.']);
        $this->assertDatabaseCount('bookings', 0);

        $this->post('/book', $this->validForm([
            'area_id' => $this->area('Mabini')->area_id,
            'barangay_id' => $this->barangay('Mabini', 'Cuambog (Pob.)')->barangay_id,
        ]))->assertRedirect(route('booking.received'));

        $booking = Booking::sole();
        $this->assertSame('Purok 3, near the chapel, Cuambog (Pob.), Mabini, Davao de Oro', $booking->fullAddress());
        $this->assertSame($booking->fullAddress(), $booking->customer->address);
    }

    public function test_one_visit_can_hold_several_services(): void
    {
        $cleaning = $this->service('Cleaning')->service_type_id;
        $repair = $this->service('Repair / Troubleshooting')->service_type_id;
        $installation = $this->service('Installation')->service_type_id;

        $this->post('/book', $this->validForm([
            'services' => [$installation, $cleaning, $repair],
            'units' => [$cleaning => 3, $repair => 1, $installation => 2],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('booking.received'));

        $booking = Booking::sole();
        $this->assertSame([$cleaning => 3, $repair => 1, $installation => 2], $booking->services->mapWithKeys(fn ($service) => [$service->service_type_id => $service->pivot->units_count])->all());
        $this->assertSame($cleaning, $booking->service_type_id);
        $this->assertSame(6, $booking->units_count);

        $this->get(route('booking.received'))->assertOk()
            ->assertSeeInOrder(['Cleaning · 3 units', 'Repair / Troubleshooting · 1 unit', 'Installation · 2 units']);
    }

    public function test_each_service_needs_its_units_and_services_must_be_real(): void
    {
        $cleaning = $this->service('Cleaning')->service_type_id;
        $repair = $this->service('Repair / Troubleshooting')->service_type_id;

        $this->post('/book', $this->validForm(['services' => [$cleaning, $repair], 'units' => [$cleaning => 1]]))
            ->assertSessionHasErrors('units.'.$repair);
        $this->post('/book', $this->validForm(['services' => [999]]))->assertSessionHasErrors('services.0');
        $this->post('/book', $this->validForm(['services' => [$cleaning, $cleaning]]))->assertSessionHasErrors('services.0');
        $this->post('/book', $this->validForm(['services' => []]))->assertSessionHasErrors(['services' => 'Pick at least one service.']);
        $this->post('/book', $this->validForm(['services' => range(1, 500)]))->assertSessionHasErrors('services');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_a_visit_is_waitlisted_when_any_of_its_services_is_full(): void
    {
        $day = CarbonImmutable::tomorrow();
        $cleaning = $this->service('Cleaning')->service_type_id;
        $installation = $this->service('Installation')->service_type_id;
        // Installation is full tomorrow (5 units, the daily guide); cleaning is open.
        Booking::factory()->scheduledOn($day)->withServices([$installation => 5])->create();

        $this->post('/book', $this->validForm())->assertRedirect(route('booking.received'));
        $this->assertSame(BookingStatus::Pending, Booking::latest('booking_id')->first()->status);

        $this->post('/book', $this->validForm([
            'contact_number' => '09998887777',
            'services' => [$cleaning, $installation],
            'units' => [$cleaning => 1, $installation => 1],
        ]))->assertRedirect(route('booking.received'));
        $this->assertSame(BookingStatus::Waitlisted, Booking::latest('booking_id')->first()->status);
    }

    public function test_not_sure_helper_suggests_the_service_for_each_answer(): void
    {
        $page = $this->get(route('booking.create'))
            ->assertOk()
            ->assertSee('id="not-sure"', false)
            ->assertDontSee('Please call the shop and we will help you choose.')
            ->getContent();

        $picks = fn (string $service): int => substr_count($page, 'data-helper-pick="'.$this->service($service)->service_type_id.'"');
        $this->assertSame(3, $picks('Cleaning'), 'Needs care, weak cooling and dripping water lead to cleaning.');
        $this->assertSame(2, $picks('Repair / Troubleshooting'), 'Not cooling at all and fault signs lead to repair.');
        $this->assertSame(1, $picks('Installation'), 'A new unit leads to installation.');

        $this->get(route('home'))->assertSee(route('booking.create').'#not-sure', false);
    }

    public function test_not_sure_helper_asks_to_call_when_the_service_is_not_offered(): void
    {
        $repair = $this->service('Repair / Troubleshooting');
        $repair->update(['status' => RecordStatus::Inactive]);

        $this->get(route('booking.create'))
            ->assertOk()
            ->assertDontSee('data-helper-pick="'.$repair->service_type_id.'"', false)
            ->assertSee('Please call the shop and we will help you choose.');
    }

    public function test_user_content_is_escaped(): void
    {
        $this->post('/book', $this->validForm(['problem_description' => '<img src=x onerror=alert(1)>']))
            ->assertRedirect(route('booking.received'));

        $this->get(route('track.show'))
            ->assertOk()
            ->assertDontSee('<img src=x onerror=alert(1)>', false);
    }

    public function test_booking_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/book', $this->validForm(['contact_number' => '0917000000'.$i]));
        }

        $this->post('/book', $this->validForm(['contact_number' => '09170000009']))->assertSessionHasErrors('form');
        $this->assertDatabaseCount('bookings', 5);
    }

    public function test_received_page_requires_the_session(): void
    {
        Booking::factory()->create();

        $this->get(route('booking.received'))->assertRedirect(route('booking.create'));
    }

    public function test_activity_log_masks_personal_data(): void
    {
        $this->post('/book', $this->validForm())->assertRedirect(route('booking.received'));

        foreach (ActivityLog::all() as $log) {
            $this->assertStringNotContainsString('09171234567', json_encode([$log->old_value, $log->new_value]));
        }
    }
}
