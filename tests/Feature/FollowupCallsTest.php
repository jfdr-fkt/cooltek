<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\FollowupReason;
use App\Enums\FollowupStatus;
use App\Enums\WarrantyStatus;
use App\Enums\WarrantyType;
use App\Models\AcUnit;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Followup;
use App\Models\User;
use App\Models\Warranty;
use App\Services\FollowupService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** S11 Follow-up Call List: built from the records, handled with Called, Booked or Skip. */
class FollowupCallsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
        $this->travelTo(CarbonImmutable::today()->setTime(9, 0));
        $this->admin = User::factory()->admin()->create();
    }

    public function test_aircons_due_for_their_yearly_cleaning_are_listed_unless_already_coming(): void
    {
        $due = $this->unitCleanedMonthsAgo(12);
        $recent = $this->unitCleanedMonthsAgo(2);
        $installedLongAgo = AcUnit::create(['customer_id' => Customer::factory()->create()->customer_id, 'brand' => 'LG', 'model' => '1HP', 'install_date' => CarbonImmutable::today()->subMonths(13)]);
        $alreadyBooked = $this->unitCleanedMonthsAgo(14);
        Booking::factory()->create(['customer_id' => $alreadyBooked->customer_id]);
        $erased = $this->unitCleanedMonthsAgo(14);
        $erased->customer->forceFill(['contact_number' => null])->save();

        app(FollowupService::class)->refresh();

        $this->assertEqualsCanonicalizing(
            [$due->unit_id, $installedLongAgo->unit_id],
            Followup::where('reason', FollowupReason::YearlyCleaning)->pluck('unit_id')->all(),
        );
        $this->assertNotContains($recent->unit_id, Followup::pluck('unit_id'));
    }

    public function test_warranties_ending_soon_and_waiting_list_days_with_room_are_listed(): void
    {
        $unit = $this->unitCleanedMonthsAgo(1);
        Warranty::create(['unit_id' => $unit->unit_id, 'warranty_type' => WarrantyType::ShopService, 'start_date' => CarbonImmutable::today()->subMonths(3), 'end_date' => CarbonImmutable::today()->addDays(5), 'status' => WarrantyStatus::Active]);
        $later = $this->unitCleanedMonthsAgo(1);
        Warranty::create(['unit_id' => $later->unit_id, 'warranty_type' => WarrantyType::ShopService, 'start_date' => CarbonImmutable::today(), 'end_date' => CarbonImmutable::today()->addDays(40), 'status' => WarrantyStatus::Active]);
        $waiting = Booking::factory()->status(BookingStatus::Waitlisted)->create(['preferred_date' => CarbonImmutable::tomorrow()]);

        app(FollowupService::class)->refresh();

        $this->assertSame([$unit->unit_id], Followup::where('reason', FollowupReason::WarrantyEnding)->pluck('unit_id')->all());
        $this->assertSame([$waiting->booking_id], Followup::where('reason', FollowupReason::WaitlistSlot)->pluck('booking_id')->all());

        // Once the request is confirmed, the call no longer applies and drops off.
        $waiting->forceFill(['status' => BookingStatus::Confirmed])->save();
        app(FollowupService::class)->refresh();
        $this->assertSame(0, Followup::where('reason', FollowupReason::WaitlistSlot)->count());
    }

    public function test_admin_works_through_the_list(): void
    {
        $unit = $this->unitCleanedMonthsAgo(12);

        $this->actingAs($this->admin)->get(route('admin.followups.index'))->assertOk()
            ->assertSee($unit->customer->full_name)->assertSee('Cleaning due')->assertSee('tel:'.$unit->customer->contact_number, false);

        $call = Followup::sole();
        $this->post(route('admin.followups.update', $call), ['status' => 'pending'])->assertSessionHasErrors('status');
        $this->post(route('admin.followups.update', $call), ['status' => 'booked'])->assertRedirect(route('admin.followups.index'));

        $call->refresh();
        $this->assertSame(FollowupStatus::Booked, $call->status);
        $this->assertSame($this->admin->user_id, $call->handled_by);

        // Handled calls are history: they stay, in the Done list, and are not listed again.
        app(FollowupService::class)->refresh();
        $this->assertSame(1, Followup::count());
        $this->get(route('admin.followups.index'))->assertSee('Nobody to call right now');
        $this->get(route('admin.followups.index', ['tab' => 'done']))->assertSee('Booked by');
    }

    public function test_the_list_is_for_administrators(): void
    {
        $this->get(route('admin.followups.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('admin.followups.index'))->assertForbidden();
    }

    private function unitCleanedMonthsAgo(int $months): AcUnit
    {
        $customer = Customer::factory()->create();
        $unit = AcUnit::create(['customer_id' => $customer->customer_id, 'brand' => 'Daikin', 'model' => '1.5HP']);
        Booking::factory()
            ->scheduledOn(CarbonImmutable::today()->subMonths($months), '09:00', BookingStatus::Completed)
            ->create(['customer_id' => $customer->customer_id, 'unit_id' => $unit->unit_id]);

        return $unit->load('customer');
    }
}
