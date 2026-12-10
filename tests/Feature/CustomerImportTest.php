<?php

namespace Tests\Feature;

use App\Enums\WarrantyStatus;
use App\Enums\WarrantyType;
use App\Models\ActivityLog;
use App\Models\AcUnit;
use App\Models\Customer;
use App\Models\User;
use App\Models\Warranty;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** F8 import of existing customer and unit records (Table 8.17): check, preview, then save. */
class CustomerImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'customer_name,contact_number,address,area,brand,model,bought_at_citi,installed_by_shop,citi_receipt_no,install_date,last_service_type,last_service_date';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));
        $this->admin = User::factory()->admin()->create();
    }

    public function test_good_rows_are_saved_after_the_preview_and_problem_rows_are_listed(): void
    {
        $existing = Customer::factory()->create(['full_name' => 'Maria Santos', 'contact_number' => '09171234567']);

        $this->upload([
            'Maria Santos (new name),0917 123 4567,,tagum,Daikin,1.5 HP,no,no,,,Cleaning,2026-11-01',
            'Pedro Penduko,0918 765 4321,"Purok 1, Apokon",Panabo,Carrier,1 HP,yes,yes,CH-1,2024-05-20,repair,2025-01-15',
            ',0919 000 0000,,Tagum,LG,1HP,,,,,,',
            'Bad Number,12345,,Tagum,LG,1HP,maybe,,,2030-01-01,,',
            'Far Away,0920 111 2222,,Manila,LG,1HP,,,,,,',
        ])->assertRedirect(route('admin.import'));

        $this->assertSame(0, AcUnit::count(), 'Nothing is saved before the preview is confirmed.');

        $this->get(route('admin.import'))->assertOk()
            ->assertSee('Ready to save')
            ->assertSee('Row 4 · (no name)')->assertSee('The customer name is missing.')
            ->assertSee('Row 5 · Bad Number')->assertSee('not a Philippine mobile number')->assertSee('must be yes or no')->assertSee('install date is in the future')
            ->assertSee('The area &quot;Manila&quot; is not one of the towns', false);

        $this->post(route('admin.import.save'))->assertRedirect(route('admin.import'))->assertSessionHas('status');

        $this->assertSame(2, AcUnit::count());
        $this->assertSame(2, Customer::count(), 'Maria was matched by number; Pedro is new.');
        $this->assertSame('Maria Santos', $existing->fresh()->full_name, 'An existing customer is not overwritten.');

        $daikin = AcUnit::where('brand', 'Daikin')->sole();
        $this->assertSame($existing->customer_id, $daikin->customer_id);
        $this->assertSame('2026-11-01', $daikin->last_service_date->format('Y-m-d'));
        $shop = Warranty::where('unit_id', $daikin->unit_id)->sole();
        $this->assertSame(WarrantyStatus::Active, $shop->status);
        $this->assertSame('2027-02-01', $shop->end_date->format('Y-m-d'));

        $carrier = AcUnit::where('brand', 'Carrier')->sole();
        $this->assertTrue($carrier->bought_at_citi);
        $this->assertSame(3, Warranty::where('unit_id', $carrier->unit_id)->count(), 'Expired shop warranty plus the two Citi Hardware ones.');
        $this->assertSame(WarrantyStatus::Expired, Warranty::where('unit_id', $carrier->unit_id)->where('warranty_type', WarrantyType::ShopService)->sole()->status);

        $this->assertSame(1, ActivityLog::where('action', 'import.saved')->count());
        $this->get(route('admin.import'))->assertSee('Download the template', false);
    }

    public function test_units_already_on_record_are_kept_only_when_ticked(): void
    {
        $customer = Customer::factory()->create(['contact_number' => '09171234567']);
        AcUnit::create(['customer_id' => $customer->customer_id, 'brand' => 'Daikin', 'model' => '1.5 HP']);

        $this->upload([
            'Maria,09171234567,,Tagum,daikin,1.5 hp,,,,,,',
            'Pedro,09187654321,,Tagum,LG,1HP,,,,,,',
            'Pedro,09187654321,,Tagum,LG,1HP,,,,,,',
        ]);
        $this->get(route('admin.import'))->assertSee('Already on record')->assertSee('Repeated in this file');

        $this->post(route('admin.import.save'), ['keep' => [4]]);

        $this->assertSame(1, AcUnit::where('brand', 'Daikin')->count(), 'Row 2 (already on record) was not ticked.');
        $this->assertSame(2, AcUnit::where('brand', 'LG')->count(), 'Row 4 was ticked and kept.');
    }

    public function test_a_file_without_the_needed_columns_or_not_a_csv_is_refused(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('admin.import.upload'), ['file' => UploadedFile::fake()->createWithContent('records.csv', "name,phone\nMaria,0917\n")])
            ->assertSessionHasErrors('file');
        $this->post(route('admin.import.upload'), ['file' => UploadedFile::fake()->create('photo.png', 10, 'image/png')])
            ->assertSessionHasErrors('file');
        $this->assertNull(session('import_preview'));
    }

    public function test_excel_files_with_semicolons_and_a_byte_order_mark_are_read(): void
    {
        $csv = "\xEF\xBB\xBF".str_replace(',', ';', self::HEADER)."\nMaria;09171234567;;Tagum;Daikin;1HP;;;;;;\n";

        $this->actingAs($this->admin)->post(route('admin.import.upload'), ['file' => UploadedFile::fake()->createWithContent('records.csv', $csv)]);
        $this->post(route('admin.import.save'));

        $this->assertSame(1, AcUnit::count());
    }

    public function test_the_preview_is_stored_encrypted_and_import_is_for_administrators(): void
    {
        $this->upload(['Maria Santos,09171234567,,Tagum,Daikin,1HP,,,,,,']);
        $this->assertStringNotContainsString('Maria', (string) session('import_preview'));

        $this->get(route('admin.import.template'))->assertOk()->assertDownload('customer_unit_import_template.csv');

        $this->actingAs(User::factory()->create())->get(route('admin.import'))->assertForbidden();
        $this->post(route('admin.import.save'))->assertForbidden();
    }

    private function upload(array $rows): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('admin.import.upload'), [
            'file' => UploadedFile::fake()->createWithContent('records.csv', self::HEADER."\n".implode("\n", $rows)."\n"),
        ]);
    }
}
