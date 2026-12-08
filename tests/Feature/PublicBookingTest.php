<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Customer;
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
    }

    private function validForm(array $overrides = []): array
    {
        return array_merge([
            'service_type_id' => $this->service('Cleaning')->service_type_id,
            'area_id' => $this->area('Tagum')->area_id,
            'preferred_date' => CarbonImmutable::tomorrow()->format('Y-m-d'),
            'units_count' => 2,
            'full_name' => 'Maria Santos',
            'contact_number' => '0917 123 4567',
            'service_address' => 'Purok 3, Visayan Village',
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

    public function test_personal_data_is_encrypted_at_rest(): void
    {
        $this->post('/book', $this->validForm())->assertRedirect(route('booking.received'));

        $customerRow = DB::table('customers')->first();
        $bookingRow = DB::table('bookings')->first();

        $this->assertStringNotContainsString('09171234567', $customerRow->contact_number);
        $this->assertStringNotContainsString('Visayan', $customerRow->address);
        $this->assertStringNotContainsString('Visayan', $bookingRow->service_address);
        $this->assertSame(PhoneNumber::hash('09171234567'), $customerRow->contact_hash);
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
        $other = $this->area('Other location')->area_id;

        $this->post('/book', $this->validForm(['area_id' => $other]))->assertSessionHasErrors('area_id');
        $this->assertDatabaseCount('bookings', 0);

        $this->post('/book', $this->validForm([
            'area_id' => $other,
            'service_type_id' => $this->service('Installation')->service_type_id,
        ]))->assertRedirect(route('booking.received'));
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_consent_is_required(): void
    {
        $this->post('/book', $this->validForm(['consent' => null]))->assertSessionHasErrors('consent');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_input_is_validated(): void
    {
        $this->post('/book', $this->validForm([
            'contact_number' => '12345',
            'full_name' => '<script>alert(1)</script>',
            'preferred_date' => CarbonImmutable::today()->format('Y-m-d'),
            'units_count' => 999,
        ]))->assertSessionHasErrors(['contact_number', 'full_name', 'preferred_date', 'units_count']);

        $this->post('/book', $this->validForm([
            'preferred_date' => CarbonImmutable::today()->addDays(60)->format('Y-m-d'),
        ]))->assertSessionHasErrors('preferred_date');

        $this->assertDatabaseCount('bookings', 0);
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
