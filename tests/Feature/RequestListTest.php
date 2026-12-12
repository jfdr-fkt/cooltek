<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Requests page: new requests and the waiting list, in the order staff pick. */
class RequestListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
    }

    public function test_requests_are_oldest_first_and_can_be_sorted_newest_first_or_by_day_wanted(): void
    {
        $now = CarbonImmutable::now();
        $first = $this->request($now->subHours(3), $now->addDays(5));
        $second = $this->request($now->subHours(2), $now->addDay());
        $third = $this->request($now->subHour(), $now->addDays(3));

        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.requests.index'))->assertOk()
            ->assertSeeInOrder([$first, $second, $third])
            ->assertSee(route('admin.requests.index', ['sort' => 'newest']), false);
        $this->get(route('admin.requests.index', ['sort' => 'newest']))->assertOk()->assertSeeInOrder([$third, $second, $first]);
        $this->get(route('admin.requests.index', ['sort' => 'day']))->assertOk()->assertSeeInOrder([$second, $third, $first]);
        $this->get(route('admin.requests.index', ['sort' => 'nonsense']))->assertOk()->assertSeeInOrder([$first, $second, $third]);
    }

    public function test_the_waiting_list_keeps_the_chosen_order(): void
    {
        $now = CarbonImmutable::now();
        $older = $this->request($now->subHours(2), $now->addDay(), BookingStatus::Waitlisted);
        $newer = $this->request($now->subHour(), $now->addDay(), BookingStatus::Waitlisted);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.requests.index', ['tab' => 'waitlist', 'sort' => 'newest']))
            ->assertOk()
            ->assertSeeInOrder([$newer, $older])
            ->assertSee(route('admin.requests.index', ['sort' => 'newest']), false);
    }

    /** A request received at $receivedAt for $day; returns the customer's name as the list shows it. */
    private function request(CarbonImmutable $receivedAt, CarbonImmutable $day, BookingStatus $status = BookingStatus::Pending): string
    {
        $booking = Booking::factory()->status($status)->create(['created_at' => $receivedAt, 'preferred_date' => $day]);

        return $booking->customer->full_name;
    }
}
