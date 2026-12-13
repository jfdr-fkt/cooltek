<?php

namespace App\Services;

use App\Enums\WarrantyStatus;
use App\Enums\WarrantyType;
use App\Models\AcUnit;
use App\Models\Booking;
use App\Models\Warranty;
use Carbon\CarbonImmutable;

/**
 * Warranty rules (Table 5.2):
 *  - Shop warranty: starts on the day a job is completed and lasts 3 months.
 *  - Citi Hardware: for units bought at Citi Hardware and installed by the shop,
 *    1 year on parts and 5 years on the compressor, from the installation date.
 *    Units bought at Citi Hardware but installed by others are marked void.
 *    Citi Hardware warranty is shown for information only.
 */
class WarrantyService
{
    public function onJobCompleted(Booking $booking, AcUnit $unit, CarbonImmutable $completedOn): void
    {
        Warranty::updateOrCreate(
            ['booking_id' => $booking->booking_id, 'warranty_type' => WarrantyType::ShopService],
            [
                'unit_id' => $unit->unit_id,
                'start_date' => $completedOn,
                'end_date' => $completedOn->addMonthsNoOverflow((int) config('cooltek.warranty.shop_months')),
                'status' => WarrantyStatus::Active,
            ],
        );

        $this->ensureCitiWarranties($unit, $booking);
    }

    /** Create the Citi Hardware records once per unit, if the unit was bought there. */
    public function ensureCitiWarranties(AcUnit $unit, ?Booking $booking = null): void
    {
        if (! $unit->bought_at_citi) {
            return;
        }

        $hasCiti = $unit->warranties()
            ->whereIn('warranty_type', [WarrantyType::CitiParts, WarrantyType::CitiCompressor])
            ->exists();

        if ($hasCiti) {
            return;
        }

        $start = $unit->install_date ?? $unit->purchase_date ?? CarbonImmutable::today();
        $authorized = $unit->installed_by_shop;

        foreach ([
            WarrantyType::CitiParts->value => (int) config('cooltek.warranty.citi_parts_years'),
            WarrantyType::CitiCompressor->value => (int) config('cooltek.warranty.citi_compressor_years'),
        ] as $type => $years) {
            $end = $start->addYearsNoOverflow($years);

            Warranty::create([
                'unit_id' => $unit->unit_id,
                'booking_id' => $booking?->booking_id,
                'warranty_type' => $type,
                'start_date' => $start,
                'end_date' => $end,
                'status' => $authorized
                    ? ($end->lt(CarbonImmutable::today()) ? WarrantyStatus::Expired : WarrantyStatus::Active)
                    : WarrantyStatus::Void,
                'void_reason' => $authorized ? null : 'Not installed by Citi Hardware or an authorized technician',
            ]);
        }
    }

    /**
     * After staff correct where or when a unit was bought or installed: the Citi Hardware records are
     * made again from the corrected details (or removed, if it was not bought there).
     */
    public function refreshCitiWarranties(AcUnit $unit): void
    {
        $citi = $unit->warranties()->whereIn('warranty_type', [WarrantyType::CitiParts, WarrantyType::CitiCompressor]);
        $bookingId = (clone $citi)->whereNotNull('booking_id')->value('booking_id');

        $citi->delete();

        $this->ensureCitiWarranties($unit, $bookingId ? Booking::find($bookingId) : null);
    }

    /** Nightly job: mark warranties whose end date has passed as expired. */
    public function refreshStatuses(): int
    {
        return Warranty::query()
            ->where('status', WarrantyStatus::Active)
            ->where('end_date', '<', CarbonImmutable::today()->format('Y-m-d'))
            ->update(['status' => WarrantyStatus::Expired]);
    }
}
