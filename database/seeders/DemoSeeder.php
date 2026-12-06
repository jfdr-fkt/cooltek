<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\ServiceArea;
use App\Models\ServiceType;
use App\Models\User;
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
        $areas = ServiceArea::pluck('area_id', 'area_name');
        $techs = User::where('role', 'technician')->orderBy('user_id')->pluck('user_id')->all();
        $admin = User::where('role', 'admin')->orderBy('user_id')->value('user_id');
        $today = CarbonImmutable::today();

        $demo = [
            // name, phone, area, service, offset days, status, time, units, tech index
            ['Sample Customer A', '09990000101', 'Tagum', $cleaning, 0, BookingStatus::Completed, '09:00', 1, 0],
            ['Sample Customer B', '09990000102', 'Tagum', $cleaning, 0, BookingStatus::InProgress, '11:00', 2, 1],
            ['Sample Customer C', '09990000103', 'Mawab', $install, 0, BookingStatus::Scheduled, '14:00', 1, 0],
            ['Sample Customer D', '09990000104', 'Mabini', $cleaning, 0, BookingStatus::Confirmed, '16:30', 1, null],
            ['Sample Customer E', '09990000105', 'Panabo', $cleaning, 1, BookingStatus::Scheduled, '09:00', 1, 2],
            ['Sample Customer F', '09990000106', 'Panabo', $cleaning, 1, BookingStatus::Scheduled, '10:30', 1, 2],
            ['Sample Customer G', '09990000107', 'Tagum', $cleaning, 1, BookingStatus::Confirmed, '13:00', 1, null],
            ['Sample Customer H', '09990000108', 'Maco', $repair, 2, BookingStatus::Pending, null, 1, null],
            ['Sample Customer I', '09990000109', 'Other location', $install, 3, BookingStatus::Pending, null, 2, null],
            ['Sample Customer J', '09990000110', 'Pantukan', $cleaning, 1, BookingStatus::Waitlisted, null, 1, null],
        ];

        foreach ($demo as [$name, $phone, $area, $service, $offset, $status, $time, $units, $tech]) {
            $customer = Customer::findByPhone($phone) ?? Customer::create([
                'area_id' => $areas[$area],
                'full_name' => $name,
                'contact_number' => $phone,
                'address' => 'Purok 1, Sample Barangay, '.$area,
            ]);

            $date = $today->addDays($offset);
            $booking = new Booking([
                'customer_id' => $customer->customer_id,
                'service_type_id' => $service->service_type_id,
                'area_id' => $areas[$area],
                'source' => $offset % 2 === 0 ? 'link' : 'messenger',
                'service_address' => 'Purok 1, Sample Barangay, '.$area,
                'preferred_date' => $date,
                'scheduled_date' => $time ? $date : null,
                'scheduled_time' => $time,
                'units_count' => $units,
                'problem_description' => $service->is($repair) ? 'Not cooling, makes a loud noise.' : null,
            ]);
            $booking->status = $status;
            $booking->confirmed_by = $time ? $admin : null;
            $booking->reference_code = ReferenceCode::generate('CT', fn ($c) => Booking::where('reference_code', $c)->exists());
            $booking->save();

            if ($tech !== null && isset($techs[$tech])) {
                $booking->technicians()->attach($techs[$tech], ['assigned_at' => now()]);
            }
        }

        $this->command?->info('Demo bookings created.');
    }
}
