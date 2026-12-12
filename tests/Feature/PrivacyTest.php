<?php

namespace Tests\Feature;

use App\Enums\DataRequestStatus;
use App\Models\AcUnit;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\DataRequest;
use App\Models\UnitSticker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Legal pages and data subject requests under RA 10173 (right to erasure). */
class PrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_legal_pages_are_public(): void
    {
        foreach (['legal.privacy', 'legal.terms', 'legal.refunds', 'legal.cookies', 'data-requests.create'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_customer_can_ask_for_deletion_and_admin_anonymizes(): void
    {
        $this->seedReferenceData();
        $customer = Customer::factory()->create(['contact_number' => '09171234567', 'full_name' => 'Maria Santos']);
        $booking = Booking::factory()->create(['customer_id' => $customer->customer_id, 'problem_description' => 'Noisy unit', 'location_pin' => '7.447812,125.807713']);
        $sticker = UnitSticker::issue(AcUnit::create(['customer_id' => $customer->customer_id, 'brand' => 'Daikin', 'model' => '1HP']), 1);

        $this->post(route('data-requests.store'), [
            'full_name' => 'Maria Santos',
            'contact_number' => '0917 123 4567',
            'request_type' => 'deletion',
        ] + $this->botTrap())->assertRedirect(route('data-requests.received'));

        $request = DataRequest::sole();
        $this->assertSame($customer->customer_id, $request->customer_id);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        // Identity confirmation and the delete tick box are both required.
        $this->post(route('admin.data-requests.resolve', $request), ['decision' => 'complete', 'resolution_note' => 'Verified by call'])
            ->assertSessionHasErrors(['confirm_identity', 'confirm_delete']);

        $this->post(route('admin.data-requests.resolve', $request), [
            'decision' => 'complete',
            'resolution_note' => 'Verified by call',
            'confirm_identity' => '1',
            'confirm_delete' => '1',
        ])->assertRedirect(route('admin.data-requests.index'));

        $customer->refresh();
        $this->assertSame(DataRequestStatus::Completed, $request->fresh()->status);
        $this->assertStringStartsWith('Removed customer', $customer->full_name);
        $this->assertNull($customer->contact_number);
        $this->assertNull($customer->address);
        $this->assertNull($booking->fresh()->problem_description);
        $this->assertNull($booking->fresh()->pin());
        $this->assertDatabaseHas('bookings', ['booking_id' => $booking->booking_id]); // job record kept for counts

        // An anonymized customer can no longer be found by the old number.
        $this->assertNull(Customer::findByPhone('09171234567'));

        // Their aircon's QR sticker no longer opens its record.
        $this->assertNotNull($sticker->fresh()->retired_at);
        $this->get(route('stickers.show', $sticker->code))->assertNotFound();
    }

    public function test_data_request_form_has_bot_protection(): void
    {
        $this->post(route('data-requests.store'), [
            'full_name' => 'Maria Santos',
            'contact_number' => '09171234567',
            'request_type' => 'access',
        ] + $this->botTrap(1))->assertSessionHasErrors('form');

        $this->assertDatabaseCount('data_requests', 0);
    }
}
