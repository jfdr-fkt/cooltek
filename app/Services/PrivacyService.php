<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\JobReport;
use App\Models\UnitSticker;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Right to erasure (RA 10173). Personal data is removed, while the job and
 * payment records stay (without names or contact details) so the shop's
 * counts and reports remain correct.
 */
class PrivacyService
{
    public function anonymizeCustomer(Customer $customer, User $admin): void
    {
        DB::transaction(function () use ($customer, $admin) {
            $bookingIds = $customer->bookings()->pluck('booking_id');

            $customer->forceFill([
                'full_name' => Customer::removedName($customer->customer_id),
                'contact_number' => null,
                'address' => null,
            ])->save();

            Booking::whereIn('booking_id', $bookingIds)->get()->each(function (Booking $booking) {
                $booking->forceFill([
                    'service_address' => '[removed on request]',
                    'location_pin' => null,
                    'barangay_id' => null,
                    'problem_description' => null,
                ])->save();
            });

            JobReport::whereIn('booking_id', $bookingIds)->update(['payment_reference' => null]);

            // The aircons' QR codes stop working, so their record can no longer be opened by scanning.
            UnitSticker::query()->active()
                ->whereIn('unit_id', $customer->units()->select('unit_id'))
                ->update(['retired_at' => now()]);

            ActivityLogger::log('privacy.customer_anonymized', 'privacy', $customer->customer_id, null, [
                'bookings_affected' => $bookingIds->count(),
            ], $admin);
        });
    }
}
