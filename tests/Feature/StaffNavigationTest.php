<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The staff tab bar: each page marks the tab it belongs to, both on the tab itself (aria-current)
 * and on <html data-tab>, which lets the highlight stay still between pages of one tab.
 */
class StaffNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
    }

    public function test_a_booking_opened_by_the_admin_belongs_to_the_requests_tab(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $booking = Booking::factory()->create();

        $html = $this->get(route('admin.bookings.show', $booking))->assertOk()->getContent();

        $this->assertSame(['page' => 'admin.requests.index', 'marked' => ['admin.requests.index']], $this->tabMarks($html));
    }

    public function test_a_technicians_job_belongs_to_the_my_jobs_tab(): void
    {
        $tech = User::factory()->create();
        $booking = Booking::factory()->scheduledOn(CarbonImmutable::today())->assignedTo($tech)->create();
        $this->actingAs($tech);

        $html = $this->get(route('tech.jobs.show', $booking))->assertOk()->getContent();

        $this->assertSame(['page' => 'tech.jobs.index', 'marked' => ['tech.jobs.index']], $this->tabMarks($html));
    }

    public function test_pages_without_the_tab_bar_name_no_tab(): void
    {
        $this->actingAs(User::factory()->mustChangePassword()->create());

        $html = $this->get(route('password.edit'))->assertOk()->getContent();

        $this->assertSame(['page' => null, 'marked' => []], $this->tabMarks($html));
    }

    /**
     * @return array{page: ?string, marked: list<string>}
     */
    private function tabMarks(string $html): array
    {
        preg_match('/<html[^>]*\sdata-tab="([^"]+)"/', $html, $page);
        preg_match_all('/<a\s[^>]*class="bottom-nav-item"[^>]*>/', $html, $links);

        $marked = array_filter($links[0], fn (string $link): bool => str_contains($link, 'aria-current="page"'));

        return [
            'page' => $page[1] ?? null,
            'marked' => array_values(array_map(fn (string $link): string => preg_replace('/.*\sdata-tab="([^"]+)".*/s', '$1', $link), $marked)),
        ];
    }
}
