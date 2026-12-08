<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Http\Controllers\Public\StickerController;
use App\Models\AcUnit;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\UnitSticker;
use App\Models\User;
use App\Services\WarrantyService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * QR stickers on aircons: printed sheets, linking in the job report, the page a scan opens (no
 * personal data), booking the unit again without a phone-number oracle, and turning codes off.
 */
class UnitStickerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $tech;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
        config(['app.url' => 'https://cooltek.example']);
        // Mornings, before the 5 PM cut-off, so "tomorrow" is open whatever time the tests run.
        $this->travelTo(CarbonImmutable::today()->setTime(9, 0));
        $this->admin = User::factory()->admin()->create();
        $this->tech = User::factory()->create();
    }

    public function test_admin_prints_sheets_and_a_reprint_leaves_out_used_stickers(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.stickers.store'))
            ->assertRedirect(route('admin.stickers.sheet', 1));
        $this->assertSame(24, UnitSticker::where('batch_no', 1)->count());

        [$used, $free] = UnitSticker::orderBy('sticker_id')->limit(2)->get()->all();
        $used->unit_id = $this->unit()->unit_id;
        $used->save();

        $this->get(route('admin.stickers.sheet', 1))
            ->assertOk()
            ->assertSee('aria-label="QR code '.$free->short_code.'"', false)
            ->assertDontSee($used->short_code)
            ->assertSee('1 already on aircons or turned off is left out.');

        $this->get(route('admin.stickers.index'))->assertOk()->assertSee('1 on aircons · 23 left');

        // Not another sheet while many printed ones are unused.
        config(['cooltek.stickers.max_unused' => 30]);
        $this->post(route('admin.stickers.store'))->assertSessionHasErrors('sheet');
        $this->assertSame(24, UnitSticker::count());
    }

    public function test_only_the_admin_manages_stickers(): void
    {
        $sticker = UnitSticker::issue(batchNo: 1);

        $this->get(route('admin.stickers.index'))->assertRedirect(route('login'));

        $this->actingAs($this->tech);
        $this->get(route('admin.stickers.index'))->assertForbidden();
        $this->post(route('admin.stickers.store'))->assertForbidden();
        $this->get(route('admin.stickers.sheet', 1))->assertForbidden();
        $this->post(route('admin.stickers.retire', $sticker))->assertForbidden();
        $this->assertNull($sticker->fresh()->retired_at);
    }

    public function test_technician_puts_a_sticker_on_the_unit_when_finishing_the_job(): void
    {
        $sticker = UnitSticker::issue(batchNo: 1);
        $booking = $this->jobInProgress();

        // Typed in small letters and without the dash.
        $this->actingAs($this->tech)
            ->post(route('tech.jobs.report', $booking), $this->completeReport(['sticker_code' => strtolower(str_replace('-', ' ', $sticker->short_code))]))
            ->assertSessionHasNoErrors();

        $unit = $booking->fresh()->unit;
        $this->assertSame($unit->unit_id, (int) $sticker->fresh()->unit_id);
        $this->assertSame(1, $unit->stickers()->count(), 'The sticker is the unit\'s code; no second one is made.');
        $this->get(route('tech.jobs.show', $booking))->assertSee($sticker->short_code);
    }

    public function test_a_sticker_on_another_unit_turned_off_or_unknown_is_refused(): void
    {
        $booking = $this->jobInProgress();
        $elsewhere = UnitSticker::issue($this->unit(), 1);
        $off = UnitSticker::issue(batchNo: 1);
        $off->retired_at = now();
        $off->save();

        $this->actingAs($this->tech);
        foreach ([
            $elsewhere->short_code => 'This sticker is already on another aircon. Use another one.',
            $off->short_code => 'This sticker was turned off. Use another one.',
            'AC-222222' => 'No sticker has this code. Check the letters printed under the QR.',
        ] as $code => $message) {
            $this->post(route('tech.jobs.report', $booking), $this->completeReport(['sticker_code' => $code]))
                ->assertSessionHasErrors(['sticker_code' => $message]);
        }

        // Nothing was saved: the job is still open and no unit was recorded.
        $this->assertSame(BookingStatus::InProgress, $booking->fresh()->status);
        $this->assertSame(0, AcUnit::where('customer_id', $booking->customer_id)->count());
        $this->assertNull($elsewhere->fresh()->retired_at);
    }

    public function test_every_finished_unit_gets_a_code_the_customer_saves_from_the_status_page(): void
    {
        $booking = $this->jobInProgress();
        $tracking = ['tracked_booking_id' => $booking->booking_id];

        $this->withSession($tracking)->get(route('track.show'))->assertOk()->assertDontSee('Book this aircon again');

        $this->actingAs($this->tech)->post(route('tech.jobs.report', $booking), $this->completeReport())->assertSessionHasNoErrors();

        $code = $booking->fresh()->unit->stickers()->sole();
        $this->assertNull($code->batch_no);
        $this->assertSame('https://cooltek.example/u/'.$code->code, $code->url());

        $this->withSession($tracking)->get(route('track.show'))
            ->assertOk()
            ->assertSee('Book this aircon again in two taps')
            ->assertSee('aria-label="QR code that opens the page of your aircon"', false)
            ->assertSee($code->url(), false);
    }

    public function test_scanning_shows_the_aircon_record_and_nothing_personal(): void
    {
        // Apokon, not Visayan Village: the shop's own address in the footer is there.
        $customer = Customer::factory()->create(['full_name' => 'Maria Santos', 'contact_number' => '09998887777', 'address' => 'Purok 3, Apokon']);
        $unit = $this->unit($customer);
        $visit = Booking::factory()
            ->scheduledOn(CarbonImmutable::today()->subMonths(5), '09:00', BookingStatus::Completed)
            ->create([
                'customer_id' => $customer->customer_id,
                'unit_id' => $unit->unit_id,
                'barangay_id' => $this->barangay('Tagum', 'Apokon')->barangay_id,
                'service_address' => 'Purok 3, near the chapel',
            ]);
        app(WarrantyService::class)->onJobCompleted($visit, $unit, CarbonImmutable::today()->subMonth());
        $sticker = UnitSticker::issue($unit, 1);

        $response = $this->get(route('stickers.show', $sticker->code))
            ->assertOk()
            ->assertSee('Daikin 1.5 HP Inverter')
            ->assertSeeInOrder(['Last service', 'Cleaning', $visit->scheduled_date->format('M j, Y')])
            ->assertSeeInOrder(['Shop warranty (3 months)', 'until '.CarbonImmutable::today()->addMonths(2)->format('M j, Y')])
            ->assertSee('<meta name="referrer" content="no-referrer">', false)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        foreach (['Maria', 'Santos', '09998887777', '0999 888 7777', 'Purok 3', 'Apokon', 'chapel'] as $personal) {
            $response->assertDontSee($personal);
        }
    }

    public function test_unknown_turned_off_and_unused_codes(): void
    {
        $this->get('/u/'.Str::random(24))->assertNotFound();
        $this->get('/u/tooShort')->assertNotFound();

        $sticker = UnitSticker::issue($this->unit(), 1);
        $this->get(route('stickers.show', $sticker->code))->assertOk();

        $sticker->retired_at = now();
        $sticker->save();
        $this->get(route('stickers.show', $sticker->code))->assertNotFound();
        $this->post(route('stickers.book', $sticker->code))->assertNotFound();

        $free = UnitSticker::issue(batchNo: 1);
        $this->get(route('stickers.show', $free->code))->assertOk()->assertSee('This sticker is not on an aircon yet');
    }

    public function test_booking_from_a_sticker_goes_on_the_unit_only_with_the_owners_number(): void
    {
        $owner = Customer::factory()->create(['contact_number' => '09171234567']);
        $unit = $this->unit($owner);
        $sticker = UnitSticker::issue($unit, 1);
        $cleaning = $this->service('Cleaning')->service_type_id;

        $this->post(route('stickers.book', $sticker->code), ['service' => $cleaning])
            ->assertRedirect(route('booking.create', ['service' => $cleaning]))
            ->assertSessionHas(StickerController::SESSION_KEY, $sticker->sticker_id);
        $this->get(route('booking.create', ['service' => $cleaning]))->assertOk()->assertSeeInOrder(['Booking for', 'Daikin 1.5 HP Inverter']);

        // Another number: the customer sees exactly what they always see, but the request is not on the unit.
        $this->post(route('booking.store'), $this->bookingForm('0918 765 4321'))->assertRedirect(route('booking.received'));
        $this->get(route('booking.received'))->assertOk()->assertDontSee('Daikin');
        $this->assertNull(Booking::latest('booking_id')->first()->unit_id);
        $this->assertFalse(session()->has(StickerController::SESSION_KEY));

        // The owner's number: the request is on the unit, so the shop sees it is a repeat customer.
        $this->post(route('stickers.book', $sticker->code), ['service' => $cleaning]);
        $this->post(route('booking.store'), $this->bookingForm('0917 123 4567'))->assertRedirect(route('booking.received'));
        $this->get(route('booking.received'))->assertOk()->assertDontSee('Daikin');
        $booking = Booking::latest('booking_id')->first();
        $this->assertSame($unit->unit_id, (int) $booking->unit_id);
        $this->assertSame($owner->customer_id, (int) $booking->customer_id);

        // "Not this aircon" books without it.
        $this->post(route('stickers.book', $sticker->code));
        $this->post(route('stickers.forget'))->assertRedirect(route('booking.create'));
        $this->get(route('booking.create'))->assertOk()->assertDontSee('Daikin 1.5 HP Inverter');
    }

    public function test_admin_adds_a_sticker_and_turns_a_code_off_from_the_booking(): void
    {
        $booking = Booking::factory()->scheduledOn(CarbonImmutable::today(), '09:00', BookingStatus::Completed)->create();
        $unit = $this->unit($booking->customer);
        $booking->unit_id = $unit->unit_id;
        $booking->save();
        $code = UnitSticker::issue($unit);
        $sticker = UnitSticker::issue(batchNo: 1);

        $this->actingAs($this->admin)->get(route('admin.bookings.show', $booking))->assertOk()->assertSee($code->short_code);

        $this->post(route('admin.bookings.sticker', $booking), ['sticker_code' => $sticker->short_code])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.bookings.show', $booking));
        $this->assertSame($unit->unit_id, (int) $sticker->fresh()->unit_id);

        $this->post(route('admin.stickers.retire', $code))->assertRedirect();
        $this->assertNotNull($code->fresh()->retired_at);
        $this->get(route('stickers.show', $code->code))->assertNotFound();
        $this->get(route('stickers.show', $sticker->code))->assertOk();
    }

    private function unit(?Customer $customer = null): AcUnit
    {
        return AcUnit::create([
            'customer_id' => ($customer ?? Customer::factory()->create())->customer_id,
            'brand' => 'Daikin',
            'model' => '1.5 HP Inverter',
        ]);
    }

    private function jobInProgress(): Booking
    {
        return Booking::factory()
            ->scheduledOn(CarbonImmutable::today(), '09:00', BookingStatus::InProgress)
            ->assignedTo($this->tech)
            ->create();
    }

    private function completeReport(array $overrides = []): array
    {
        return array_merge([
            'action' => 'complete',
            'brand' => 'Daikin',
            'model' => '1.5HP split',
            'work_done' => 'General cleaning',
            'assessed_price' => '1500',
            'payment_method' => 'cash',
            'amount_paid' => '1500',
        ], $overrides);
    }

    private function bookingForm(string $phone): array
    {
        $cleaning = $this->service('Cleaning')->service_type_id;

        return [
            'services' => [$cleaning],
            'units' => [$cleaning => 1],
            'area_id' => $this->area('Tagum')->area_id,
            'barangay_id' => $this->barangay('Tagum', 'Visayan Village')->barangay_id,
            'preferred_date' => CarbonImmutable::tomorrow()->format('Y-m-d'),
            'full_name' => 'Juan Dela Cruz',
            'contact_number' => $phone,
            'service_address' => 'Purok 3, near the chapel',
            'consent' => '1',
        ] + $this->botTrap();
    }
}
