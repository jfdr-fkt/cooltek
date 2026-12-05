<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Track Booking Status: needs both the reference code and the mobile number. */
class TrackBookingTest extends TestCase
{
    use RefreshDatabase;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();

        $customer = Customer::factory()->create(['contact_number' => '09171234567']);
        $this->booking = Booking::factory()->create(['customer_id' => $customer->customer_id]);
    }

    public function test_code_and_number_together_open_the_status(): void
    {
        $this->post('/track', [
            'reference_code' => strtolower($this->booking->reference_code),
            'contact_number' => '0917-123-4567',
        ])->assertRedirect(route('track.show'));

        $this->get(route('track.show'))->assertOk()->assertSee($this->booking->reference_code);
    }

    public function test_wrong_number_gives_the_same_generic_error(): void
    {
        $this->post('/track', ['reference_code' => $this->booking->reference_code, 'contact_number' => '09999999999'])
            ->assertSessionHasErrors(['reference_code' => 'We could not find a booking with that code and mobile number.']);

        $this->post('/track', ['reference_code' => 'CT-ZZZZZZ', 'contact_number' => '09171234567'])
            ->assertSessionHasErrors(['reference_code' => 'We could not find a booking with that code and mobile number.']);

        $this->get(route('track.show'))->assertRedirect(route('track.create'));
    }

    public function test_status_page_has_no_booking_id_in_url_and_requires_session(): void
    {
        $this->get('/track/status?id='.$this->booking->booking_id)->assertRedirect(route('track.create'));
    }

    public function test_lookup_is_rate_limited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post('/track', ['reference_code' => 'CT-ZZZZZZ', 'contact_number' => '09171234567']);
        }

        $this->post('/track', ['reference_code' => $this->booking->reference_code, 'contact_number' => '09171234567'])
            ->assertSessionHasErrors('form');
    }

    public function test_customer_can_cancel_a_pending_booking(): void
    {
        $this->withSession(['tracked_booking_id' => $this->booking->booking_id])
            ->post('/track/cancel', ['reason' => 'not_needed'])
            ->assertRedirect(route('track.show'));

        $this->assertSame(BookingStatus::Cancelled, $this->booking->fresh()->status);
    }

    public function test_customer_cannot_cancel_a_job_in_progress(): void
    {
        $this->booking->status = BookingStatus::InProgress;
        $this->booking->save();

        $this->withSession(['tracked_booking_id' => $this->booking->booking_id])
            ->post('/track/cancel', ['reason' => 'other'])
            ->assertSessionHas('error');

        $this->assertSame(BookingStatus::InProgress, $this->booking->fresh()->status);
    }

    public function test_done_button_clears_access(): void
    {
        $this->withSession(['tracked_booking_id' => $this->booking->booking_id])
            ->post('/track/done')
            ->assertRedirect(route('home'));

        $this->get(route('track.show'))->assertRedirect(route('track.create'));
    }
}
