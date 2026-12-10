<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Support\BookingWindow;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** S13 Booking days: the days of the week customers can book, the cut-off, and single-day marks. */
class BookingDaysTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
        $this->admin = User::factory()->admin()->create();
        // Mornings, before the default 5 PM cut-off, so "tomorrow" is open whatever time the tests run.
        $this->travelTo(CarbonImmutable::today()->setTime(9, 0));
    }

    /** A public request for one cleaning on the given day. */
    private function requestFor(CarbonImmutable $day, string $phone = '09171234567'): array
    {
        $cleaning = $this->service('Cleaning')->service_type_id;

        return [
            'services' => [$cleaning],
            'units' => [$cleaning => 1],
            'area_id' => $this->area('Tagum')->area_id,
            'barangay_id' => $this->barangay('Tagum', 'Apokon')->barangay_id,
            'preferred_date' => $day->format('Y-m-d'),
            'full_name' => 'Juan Dela Cruz',
            'contact_number' => $phone,
            'service_address' => 'Purok 1',
            'consent' => '1',
        ] + $this->botTrap();
    }

    private function nextSundayInTheWindow(): CarbonImmutable
    {
        return CarbonImmutable::tomorrow()->isSunday() ? CarbonImmutable::tomorrow() : CarbonImmutable::tomorrow()->next(CarbonImmutable::SUNDAY);
    }

    public function test_admin_sets_the_days_customers_can_book_and_the_cut_off(): void
    {
        $this->actingAs($this->admin)
            ->from(route('admin.settings'))
            ->put(route('admin.settings.booking-days.update'), ['open_days' => ['6', '1', '2', '3', '4', '5'], 'cutoff_time' => '15:30'])
            ->assertRedirect(route('admin.settings'))
            ->assertSessionHas('status', 'Booking days saved. Customers can book Monday to Saturday.');

        $this->assertSame('1,2,3,4,5,6', Setting::valueOf(BookingWindow::OPEN_DAYS));
        $this->assertSame('15:30', Setting::valueOf(BookingWindow::CUTOFF));
        $this->assertSame('3:30 PM', BookingWindow::cutoffLabel());
        $this->assertTrue(ActivityLog::where('action', 'settings.booking_days_updated')->exists());
    }

    public function test_a_day_of_the_week_the_shop_does_not_take_is_hidden_and_refused(): void
    {
        Setting::put(BookingWindow::OPEN_DAYS, '1,2,3,4,5,6', $this->admin);
        $sunday = $this->nextSundayInTheWindow();
        $monday = $sunday->addDay();

        $page = $this->get(route('booking.create'))->assertOk()->assertSee('We take bookings Monday to Saturday');
        $this->assertMatchesRegularExpression('/<div\s+hidden\s*>\s*<input[^>]*id="day-'.$sunday->format('Y-m-d').'"[^>]*disabled/', $page->getContent());
        $this->assertDoesNotMatchRegularExpression('/<div\s+hidden\s*>\s*<input[^>]*id="day-'.$monday->format('Y-m-d').'"/', $page->getContent());

        $this->post('/book', $this->requestFor($sunday))
            ->assertSessionHasErrors(['preferred_date' => 'That day is not available. Please pick another day.']);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_marking_a_day_available_opens_it_even_on_a_day_the_shop_does_not_take(): void
    {
        Setting::put(BookingWindow::OPEN_DAYS, '1,2,3,4,5,6', $this->admin);
        $sunday = $this->nextSundayInTheWindow();

        $this->actingAs($this->admin)
            ->post(route('admin.settings.days.store'), ['status_date' => $sunday->format('Y-m-d'), 'status' => 'open'])
            ->assertSessionHas('status', $sunday->format('D, M j').' marked Available.');
        auth()->logout();

        $this->post('/book', $this->requestFor($sunday))->assertRedirect(route('booking.received'));
    }

    public function test_a_day_can_only_be_marked_available_or_not_available(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.settings.days.store'), ['status_date' => CarbonImmutable::tomorrow()->format('Y-m-d'), 'status' => 'full'])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseCount('day_status', 0);
    }

    public function test_the_cut_off_for_tomorrow_follows_the_setting(): void
    {
        Setting::put(BookingWindow::CUTOFF, '12:00', $this->admin);
        $this->travelTo(CarbonImmutable::today()->setTime(12, 30));

        $this->post('/book', $this->requestFor(CarbonImmutable::tomorrow()))
            ->assertSessionHasErrors(['preferred_date' => 'Requests for tomorrow close at 12 PM. Please pick a day from '.CarbonImmutable::today()->addDays(2)->format('D, M j').' onward.']);
    }

    public function test_booking_days_need_a_real_day_and_time(): void
    {
        $this->actingAs($this->admin);

        $this->put(route('admin.settings.booking-days.update'), ['open_days' => [], 'cutoff_time' => '17:00'])
            ->assertSessionHasErrors(['open_days' => 'Tick at least one day customers can book.']);
        $this->put(route('admin.settings.booking-days.update'), ['open_days' => ['8'], 'cutoff_time' => '17:00'])
            ->assertSessionHasErrors('open_days.0');
        $this->put(route('admin.settings.booking-days.update'), ['open_days' => ['1'], 'cutoff_time' => '25:00'])
            ->assertSessionHasErrors('cutoff_time');

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_only_the_administrator_changes_booking_days(): void
    {
        $this->actingAs(User::factory()->create())
            ->put(route('admin.settings.booking-days.update'), ['open_days' => ['1'], 'cutoff_time' => '17:00'])
            ->assertForbidden();

        $this->assertDatabaseCount('settings', 0);
    }
}
