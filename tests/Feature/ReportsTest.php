<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\JobReport;
use App\Models\User;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** S12 Reports (F7): numbers for a date range, charts, CSV export. */
class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $tech;

    private CarbonImmutable $from;

    private CarbonImmutable $to;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));
        $this->admin = User::factory()->admin()->create();
        $this->tech = User::factory()->create(['full_name' => 'Jose Reyes']);
        $this->from = CarbonImmutable::parse('2026-12-01');
        $this->to = CarbonImmutable::parse('2026-12-10');
    }

    public function test_the_numbers_count_completed_jobs_in_the_range_only(): void
    {
        $this->job('2026-12-02', 1500, PaymentMethod::Cash);
        $this->job('2026-12-05', 2500, PaymentMethod::Gcash, [$this->service('Repair / Troubleshooting')->service_type_id => 2]);
        $this->job('2026-12-05', 1000, PaymentMethod::Gcash);
        $this->job('2026-11-25', 9000, PaymentMethod::Cash); // the 10 days before
        $this->job('2026-12-12', 9000, PaymentMethod::Cash); // after the range
        Booking::factory()->scheduledOn(CarbonImmutable::parse('2026-12-04'))->create(); // not done yet

        $report = app(ReportService::class)->build($this->from, $this->to);

        $this->assertSame(3, $report['jobs']);
        $this->assertSame(5000.0, $report['earnings']);
        $this->assertSame(['jobs' => 1, 'earnings' => 9000.0], $report['previous']);
        $this->assertEqualsCanonicalizing([1500.0, 3500.0], array_column($report['byPayment'], 'amount'));
        $this->assertSame(['label' => 'Repair / Troubleshooting', 'jobs' => 1, 'units' => 2], collect($report['byService'])->firstWhere('label', 'Repair / Troubleshooting'));
        $this->assertSame('day', $report['timeline']['step']);
        $this->assertCount(10, $report['timeline']['points']);
        $this->assertSame(2, collect($report['timeline']['points'])->firstWhere('short', 'Dec 5')['jobs']);
        $this->assertSame([['label' => 'Jose Reyes', 'jobs' => 3]], $report['byTechnician']);

        $this->actingAs($this->admin)
            ->get(route('admin.reports', ['from' => '2026-12-01', 'to' => '2026-12-10']))
            ->assertOk()
            ->assertSee('Dec 1 to Dec 10, 2026')
            ->assertSee('₱5,000')
            ->assertSee('▲ 2 more than the 10 days before')
            ->assertSee('▼ ₱4,000 fewer than the 10 days before')
            ->assertSee('Mon, Dec 7');
    }

    public function test_longer_ranges_group_by_week_then_month(): void
    {
        $service = app(ReportService::class);

        $this->assertSame('week', $service->build(CarbonImmutable::parse('2026-10-01'), $this->to)['timeline']['step']);
        $this->assertSame('month', $service->build(CarbonImmutable::parse('2026-01-01'), $this->to)['timeline']['step']);
    }

    public function test_csv_export_lists_the_jobs_without_contact_details_and_defuses_formulas(): void
    {
        $customer = Customer::factory()->create(['full_name' => '=HYPERLINK("http://evil.example")', 'contact_number' => '09171234567']);
        $this->job('2026-12-03', 1800, PaymentMethod::Gcash, customer: $customer);
        $this->job('2026-11-01', 999, PaymentMethod::Cash);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.reports.export', ['from' => '2026-12-01', 'to' => '2026-12-10']))
            ->assertOk()
            ->assertDownload('cooltek-jobs-2026-12-01-to-2026-12-10.csv');
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBFDate,", $csv);
        $this->assertStringContainsString('"\'=HYPERLINK(""http://evil.example"")"', $csv);
        $this->assertStringNotContainsString('0917', $csv);
        $this->assertStringNotContainsString('999', $csv);
        $this->assertSame(2, substr_count(trim($csv), "\n") + 1, 'Header and one job.');
    }

    public function test_dates_are_checked_and_reports_are_for_administrators(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.reports', ['from' => '2026-12-10', 'to' => '2026-12-01']))
            ->assertSessionHasErrors('to');

        $this->actingAs($this->tech)->get(route('admin.reports'))->assertForbidden();
        $this->actingAs($this->tech)->get(route('admin.reports.export'))->assertForbidden();
    }

    /** @param  array<int, int>|null  $services */
    private function job(string $date, float $paid, PaymentMethod $method, ?array $services = null, ?Customer $customer = null): Booking
    {
        $factory = Booking::factory()->scheduledOn(CarbonImmutable::parse($date), '09:00', BookingStatus::Completed)->assignedTo($this->tech);
        $booking = ($services ? $factory->withServices($services) : $factory)
            ->create($customer ? ['customer_id' => $customer->customer_id] : []);

        JobReport::create(['booking_id' => $booking->booking_id, 'work_done' => 'Done', 'assessed_price' => $paid, 'amount_paid' => $paid, 'payment_method' => $method]);

        return $booking;
    }
}
