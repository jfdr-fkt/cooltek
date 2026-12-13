<?php

namespace Tests\Feature;

use App\Enums\WarrantyType;
use App\Models\ActivityLog;
use App\Models\AcUnit;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use App\Models\Warranty;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Customer and unit records: find, correct, add an aircon, delete, remove personal data. */
class CustomerRecordsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
    }

    public function test_staff_find_a_customer_by_part_of_the_name_or_the_whole_number(): void
    {
        $maria = Customer::factory()->create(['full_name' => 'Maria Santos', 'contact_number' => '09171234567']);
        $jose = Customer::factory()->create(['full_name' => 'Jose Rizal', 'contact_number' => '09181234567']);

        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.customers.index'))->assertOk()->assertSeeInOrder([$jose->full_name, $maria->full_name]);
        $this->get(route('admin.customers.index', ['q' => 'sant']))->assertOk()->assertSee('Maria Santos')->assertDontSee('Jose Rizal');
        $this->get(route('admin.customers.index', ['q' => '0917 123 4567']))->assertOk()->assertSee('Maria Santos')->assertDontSee('Jose Rizal');
        $this->get(route('admin.customers.index', ['q' => '1234567']))->assertOk()->assertDontSee('Maria Santos')->assertDontSee('Jose Rizal');
        $this->get(route('admin.customers.show', $maria))->assertOk()->assertSee('0917 123 4567');
    }

    public function test_technicians_cannot_open_or_change_customer_records(): void
    {
        $customer = Customer::factory()->create();

        $this->actingAs(User::factory()->create());

        $this->get(route('admin.customers.index'))->assertForbidden();
        $this->get(route('admin.customers.show', $customer))->assertForbidden();
        $this->delete(route('admin.customers.destroy', $customer))->assertForbidden();
        $this->assertModelExists($customer);
    }

    public function test_an_admin_corrects_a_customer_and_the_log_keeps_no_personal_data(): void
    {
        $customer = Customer::factory()->create(['full_name' => 'Maria Santos', 'contact_number' => '09171234567', 'address' => 'Purok 1']);
        Customer::factory()->create(['contact_number' => '09189998888']);

        $this->actingAs(User::factory()->admin()->create());

        $this->put(route('admin.customers.update', $customer), ['full_name' => 'Maria  Santos-Cruz', 'contact_number' => '0918 999 8888', 'area_id' => $customer->area_id, 'address' => ''])
            ->assertSessionHasErrors('contact_number');

        $this->put(route('admin.customers.update', $customer), ['full_name' => 'Maria  Santos-Cruz', 'contact_number' => '+63 917 765 4321', 'area_id' => $customer->area_id, 'address' => 'Purok 2, Apokon'])
            ->assertRedirect(route('admin.customers.show', $customer));

        $customer->refresh();
        $this->assertSame('Maria Santos-Cruz', $customer->full_name);
        $this->assertSame('09177654321', $customer->contact_number);
        $this->assertSame('Purok 2, Apokon', $customer->address);
        $this->assertTrue(Customer::findByPhone('09177654321')->is($customer));

        $log = ActivityLog::where('action', 'customer.updated')->sole();
        $this->assertStringNotContainsString('Santos', $log->old_value.$log->new_value);
        $this->assertStringNotContainsString('7654321', $log->new_value);
    }

    public function test_a_customer_without_jobs_is_deleted_with_their_aircons(): void
    {
        $customer = Customer::factory()->create();
        $unit = AcUnit::create(['customer_id' => $customer->customer_id, 'brand' => 'Carrier', 'model' => 'Window 1 HP']);

        $this->actingAs(User::factory()->admin()->create())
            ->delete(route('admin.customers.destroy', $customer))
            ->assertRedirect(route('admin.customers.index'));

        $this->assertModelMissing($customer);
        $this->assertModelMissing($unit);
        $this->assertDatabaseHas('activity_logs', ['action' => 'customer.deleted', 'record_id' => $customer->customer_id]);
    }

    public function test_a_customer_with_jobs_stays_and_only_their_personal_data_can_be_removed(): void
    {
        $booking = Booking::factory()->create();
        $customer = $booking->customer;

        $this->actingAs(User::factory()->admin()->create());

        $this->delete(route('admin.customers.destroy', $customer))->assertSessionHas('error');
        $this->assertModelExists($customer);

        $this->post(route('admin.customers.remove-personal-data', $customer))->assertRedirect(route('admin.customers.show', $customer));

        $customer->refresh();
        $this->assertTrue($customer->isRemoved());
        $this->assertNull($customer->contact_number);
        $this->assertModelExists($booking);

        $this->get(route('admin.customers.edit', $customer))->assertRedirect(route('admin.customers.show', $customer));
        $this->put(route('admin.customers.update', $customer), ['full_name' => 'Back Again', 'contact_number' => '09170001111', 'area_id' => $customer->area_id])->assertStatus(409);
        $this->post(route('admin.customers.remove-personal-data', $customer))->assertStatus(409);
    }

    public function test_an_aircon_bought_at_citi_gets_its_warranty_and_a_correction_recalculates_it(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-13 10:00'));
        $customer = Customer::factory()->create();

        $this->actingAs(User::factory()->admin()->create());

        $this->post(route('admin.units.store', $customer), ['brand' => 'Carrier', 'model' => '1.5 HP split', 'bought_at_citi' => '1', 'citi_receipt_no' => 'R-1001', 'installed_by_shop' => '1', 'install_date' => '2025-06-01'])
            ->assertRedirect(route('admin.customers.show', $customer));

        $unit = $customer->units()->sole();
        $compressor = Warranty::where('unit_id', $unit->unit_id)->where('warranty_type', WarrantyType::CitiCompressor)->sole();
        $this->assertSame('2030-06-01', $compressor->end_date->format('Y-m-d'));

        $this->put(route('admin.units.update', $unit), ['brand' => 'Carrier', 'model' => '1.5 HP split', 'bought_at_citi' => '1', 'citi_receipt_no' => 'R-1001', 'installed_by_shop' => '1', 'install_date' => '2026-01-15'])
            ->assertRedirect(route('admin.customers.show', $customer));
        $this->assertSame('2031-01-15', Warranty::where('unit_id', $unit->unit_id)->where('warranty_type', WarrantyType::CitiCompressor)->sole()->end_date->format('Y-m-d'));

        $this->put(route('admin.units.update', $unit), ['brand' => 'Carrier', 'model' => '1.5 HP split', 'installed_by_shop' => '1', 'install_date' => '2026-01-15'])
            ->assertRedirect(route('admin.customers.show', $customer));
        $this->assertSame(0, Warranty::where('unit_id', $unit->unit_id)->count());
        $this->assertNull($unit->refresh()->citi_receipt_no);

        $this->put(route('admin.units.update', $unit), ['brand' => 'Carrier', 'model' => '1.5 HP split', 'purchase_date' => '2026-02-01', 'install_date' => '2026-01-15'])
            ->assertSessionHasErrors('install_date');
        $this->put(route('admin.units.update', $unit), ['brand' => 'Carrier', 'model' => '1.5 HP split', 'install_date' => '2026-12-14'])
            ->assertSessionHasErrors('install_date');
    }

    public function test_an_aircon_with_a_job_on_record_cannot_be_deleted(): void
    {
        $booking = Booking::factory()->create();
        $recorded = AcUnit::create(['customer_id' => $booking->customer_id, 'brand' => 'Koppel', 'model' => '1 HP']);
        $booking->update(['unit_id' => $recorded->unit_id]);
        $mistake = AcUnit::create(['customer_id' => $booking->customer_id, 'brand' => 'Typo', 'model' => '1 HP']);

        $this->actingAs(User::factory()->admin()->create());

        $this->delete(route('admin.units.destroy', $recorded))->assertSessionHas('error');
        $this->assertModelExists($recorded);

        $this->delete(route('admin.units.destroy', $mistake))->assertRedirect(route('admin.customers.show', $booking->customer_id));
        $this->assertModelMissing($mistake);
    }
}
