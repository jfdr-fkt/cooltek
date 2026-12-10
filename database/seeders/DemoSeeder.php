<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Models\AcUnit;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\JobReport;
use App\Models\ServiceArea;
use App\Models\ServiceType;
use App\Models\UnitSticker;
use App\Models\User;
use App\Services\WarrantyService;
use App\Support\ReferenceCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Fictional demo data for presentations and testing. All names and numbers are made up.
 * Refuses to run in production unless the site is an online demo (COOLTEK_DEMO=true),
 * and does nothing if bookings already exist.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() && ! config('cooltek.demo.enabled')) {
            throw new RuntimeException('DemoSeeder must not run in production.');
        }

        if (Booking::query()->exists()) {
            $this->command?->info('Bookings already exist; demo bookings skipped.');

            return;
        }

        $cleaning = ServiceType::where('type_name', 'Cleaning')->firstOrFail();
        $repair = ServiceType::where('type_name', 'like', 'Repair%')->firstOrFail();
        $install = ServiceType::where('type_name', 'Installation')->firstOrFail();
        $areas = ServiceArea::with('barangays')->get()->keyBy('area_name');
        $techs = User::where('role', 'technician')->orderBy('user_id')->pluck('user_id')->all();
        $admin = User::where('role', 'admin')->orderBy('user_id')->value('user_id');
        $today = CarbonImmutable::today();

        $demo = [
            // name, phone, area, [service id => units], offset days, status, time, tech indexes (a crew when several)
            ['Sample Customer A', '09990000101', 'Tagum', [$cleaning->service_type_id => 1], 0, BookingStatus::Completed, '09:00', [0]],
            ['Sample Customer B', '09990000102', 'Tagum', [$cleaning->service_type_id => 2], 0, BookingStatus::InProgress, '11:00', [1]],
            ['Sample Customer C', '09990000103', 'Mawab', [$install->service_type_id => 1], 0, BookingStatus::Scheduled, '14:00', [0, 1]],
            ['Sample Customer D', '09990000104', 'Mabini', [$cleaning->service_type_id => 1], 0, BookingStatus::Confirmed, '16:30', []],
            ['Sample Customer E', '09990000105', 'Panabo', [$cleaning->service_type_id => 1], 1, BookingStatus::Scheduled, '09:00', [2]],
            ['Sample Customer F', '09990000106', 'Panabo', [$cleaning->service_type_id => 1], 1, BookingStatus::Scheduled, '10:30', [2]],
            ['Sample Customer G', '09990000107', 'Tagum', [$cleaning->service_type_id => 1], 1, BookingStatus::Confirmed, '13:00', []],
            ['Sample Customer H', '09990000108', 'Maco', [$repair->service_type_id => 1], 2, BookingStatus::Pending, null, []],
            ['Sample Customer I', '09990000109', 'Other location', [$install->service_type_id => 2], 3, BookingStatus::Pending, null, []],
            ['Sample Customer J', '09990000110', 'Pantukan', [$cleaning->service_type_id => 1], 1, BookingStatus::Waitlisted, null, []],
            // One visit, three jobs: cleaning of the old units, a repair, and installation in the new rooms.
            ['Sample Customer K', '09990000111', 'Tagum', [$cleaning->service_type_id => 3, $repair->service_type_id => 1, $install->service_type_id => 2], 2, BookingStatus::Pending, null, []],
        ];

        foreach ($demo as [$name, $phone, $areaName, $services, $offset, $status, $time, $crew]) {
            $area = $areas[$areaName];
            // A real barangay of the town (the first on its list); "Other location" has none.
            $barangay = $area->barangays->first();
            $street = $barangay ? 'Purok 1' : 'Purok 1, Sample Barangay, Sample Town';
            ksort($services);

            $date = $today->addDays($offset);
            $booking = new Booking([
                'service_type_id' => array_key_first($services),
                'area_id' => $area->area_id,
                'barangay_id' => $barangay?->barangay_id,
                'source' => $offset % 2 === 0 ? 'link' : 'messenger',
                'service_address' => $street,
                'preferred_date' => $date,
                'scheduled_date' => $time ? $date : null,
                'scheduled_time' => $time,
                'units_count' => array_sum($services),
                'problem_description' => isset($services[$repair->service_type_id]) ? 'Not cooling, makes a loud noise.' : null,
            ]);

            $customer = Customer::findByPhone($phone) ?? Customer::create([
                'area_id' => $area->area_id,
                'full_name' => $name,
                'contact_number' => $phone,
                'address' => $booking->fullAddress(),
            ]);

            $booking->customer_id = $customer->customer_id;
            $booking->status = $status;
            $booking->confirmed_by = $time ? $admin : null;
            $booking->reference_code = ReferenceCode::generate('CT', fn ($c) => Booking::where('reference_code', $c)->exists());
            $booking->save();

            $booking->services()->attach(array_map(fn (int $units): array => ['units_count' => $units], $services));

            $members = array_values(array_filter(array_map(fn (int $index): ?int => $techs[$index] ?? null, $crew)));
            if ($members !== []) {
                $booking->technicians()->attach(array_fill_keys($members, ['assigned_at' => now()]));
            }
        }

        $this->seedUnitAndStickers($today);
        $this->seedPastJobs($today, $areas->all(), $cleaning, $repair);

        $this->command?->info('Demo bookings created.');
    }

    /**
     * The finished job has its report and unit, with the shop warranty, and a sheet of QR stickers
     * is printed; the first sticker is on that unit, so scanning shows its record.
     */
    private function seedUnitAndStickers(CarbonImmutable $today): void
    {
        $done = Booking::query()->where('status', BookingStatus::Completed)->orderBy('booking_id')->first();
        $unit = null;

        if ($done) {
            $unit = AcUnit::create([
                'customer_id' => $done->customer_id,
                'brand' => 'Carrier',
                'model' => '1.0 HP Inverter',
                'installed_by_shop' => true,
                'install_date' => $today->subYear(),
            ]);
            $done->unit_id = $unit->unit_id;
            $done->save();

            JobReport::create([
                'booking_id' => $done->booking_id,
                'started_at' => $today->setTime(9, 10),
                'finished_at' => $today->setTime(10, 25),
                'findings' => 'Dusty filter and coil.',
                'work_done' => 'General cleaning, drain flushed.',
                'assessed_price' => 1500,
                'payment_method' => PaymentMethod::Cash,
                'amount_paid' => 1500,
            ]);

            app(WarrantyService::class)->onJobCompleted($done, $unit, $today);
        }

        for ($i = 0; $i < (int) config('cooltek.stickers.per_sheet'); $i++) {
            UnitSticker::issue($i === 0 ? $unit : null, batchNo: 1);
        }
    }

    /**
     * Two past customers for the follow-up call list: an aircon cleaned a year ago (cleaning due)
     * and a repair whose 3-month shop warranty ends in about ten days.
     */
    private function seedPastJobs(CarbonImmutable $today, array $areas, ServiceType $cleaning, ServiceType $repair): void
    {
        foreach ([
            ['Sample Customer L', '09990000112', 'Tagum', $cleaning, $today->subYear(), 'LG', '1.5 HP Dual Inverter'],
            ['Sample Customer M', '09990000113', 'Panabo', $repair, $today->subDays(80), 'Panasonic', '1.0 HP Window'],
        ] as [$name, $phone, $areaName, $service, $date, $brand, $model]) {
            $area = $areas[$areaName];
            $barangay = $area->barangays->first();
            $customer = Customer::create(['area_id' => $area->area_id, 'full_name' => $name, 'contact_number' => $phone, 'address' => 'Purok 2, '.$barangay?->barangay_name]);
            $unit = AcUnit::create(['customer_id' => $customer->customer_id, 'brand' => $brand, 'model' => $model]);

            $booking = new Booking([
                'service_type_id' => $service->service_type_id,
                'area_id' => $area->area_id,
                'barangay_id' => $barangay?->barangay_id,
                'source' => 'messenger',
                'service_address' => 'Purok 2',
                'preferred_date' => $date,
                'scheduled_date' => $date,
                'scheduled_time' => '10:00',
                'units_count' => 1,
            ]);
            $booking->customer_id = $customer->customer_id;
            $booking->unit_id = $unit->unit_id;
            $booking->status = BookingStatus::Completed;
            $booking->reference_code = ReferenceCode::generate('CT', fn ($c) => Booking::where('reference_code', $c)->exists());
            $booking->save();
            $booking->services()->attach($service->service_type_id, ['units_count' => 1]);

            JobReport::create([
                'booking_id' => $booking->booking_id,
                'started_at' => $date->setTime(10, 5),
                'finished_at' => $date->setTime(11, 20),
                'work_done' => $service === $cleaning ? 'General cleaning.' : 'Replaced the capacitor.',
                'assessed_price' => $service === $cleaning ? 1200 : 1800,
                'payment_method' => PaymentMethod::Gcash,
                'amount_paid' => $service === $cleaning ? 1200 : 1800,
            ]);

            app(WarrantyService::class)->onJobCompleted($booking, $unit, $date);
        }
    }
}
