<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\BookingActionException;
use App\Models\AcUnit;
use App\Models\Booking;
use App\Models\JobReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Job report and payment record (feature F5), and the hand-off to the unit and
 * warranty record (feature F6) when the technician marks the job completed.
 */
class JobReportService
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly WarrantyService $warranties,
        private readonly StickerService $stickers,
    ) {}

    /** Save what is filled in so far without completing the job. */
    public function saveDraft(Booking $booking, array $data, User $technician): JobReport
    {
        if (! in_array($booking->status, [BookingStatus::InProgress, BookingStatus::Scheduled, BookingStatus::Delayed, BookingStatus::Confirmed], true)) {
            throw new BookingActionException(__('This job can no longer be edited.'));
        }

        return DB::transaction(function () use ($booking, $data, $technician) {
            $report = JobReport::firstOrNew(['booking_id' => $booking->booking_id]);
            $report->fill($this->reportFields($data));
            $report->save();

            ActivityLogger::log('job.draft_saved', 'jobs', $booking->booking_id, null, [
                'assessed_price' => $report->assessed_price,
                'payment_method' => $report->payment_method,
            ], $technician);

            return $report;
        });
    }

    /**
     * Save the report, record the unit (and the QR sticker put on it), mark the booking
     * Completed and start the warranties. Everything happens in one transaction: if one
     * step fails, nothing is saved.
     */
    public function complete(Booking $booking, array $data, User $technician): Booking
    {
        return DB::transaction(function () use ($booking, $data, $technician) {
            $booking = Booking::query()->with('customer')->lockForUpdate()->findOrFail($booking->booking_id);

            if ($booking->status !== BookingStatus::InProgress) {
                throw new BookingActionException(__('Tap "Start job" before completing it.'));
            }

            $unit = $this->resolveUnit($booking, $data);

            if (filled($data['sticker_code'] ?? null)) {
                $this->stickers->link($data['sticker_code'], $unit, $technician);
            }

            // Every recorded unit has a QR code; without a sticker the customer saves it from the status page.
            $this->stickers->ensureCode($unit);

            $report = JobReport::firstOrNew(['booking_id' => $booking->booking_id]);
            $report->fill($this->reportFields($data) + ['finished_at' => now()]);
            $report->started_at ??= now();
            $report->save();

            $booking->unit_id = $unit->unit_id;
            $this->bookings->transition($booking, BookingStatus::Completed);
            $booking->save();

            $this->warranties->onJobCompleted($booking, $unit, CarbonImmutable::today());

            ActivityLogger::log('job.completed', 'jobs', $booking->booking_id, null, [
                'unit_id' => $unit->unit_id,
                'assessed_price' => $report->assessed_price,
                'amount_paid' => $report->amount_paid,
                'payment_method' => $report->payment_method,
            ], $technician);

            return $booking;
        });
    }

    private function resolveUnit(Booking $booking, array $data): AcUnit
    {
        if (! empty($data['unit_id'])) {
            // Validation already limits unit_id to this customer's units; checked again here.
            return AcUnit::where('customer_id', $booking->customer_id)->findOrFail($data['unit_id']);
        }

        // Installation only: the new unit is the one put in today. A visit that also cleans or repairs
        // may be recording one of the other units, so there the technician says.
        $isInstall = $booking->isInstallationOnly();

        return AcUnit::create([
            'customer_id' => $booking->customer_id,
            'brand' => $data['brand'],
            'model' => $data['model'],
            'bought_at_citi' => (bool) ($data['bought_at_citi'] ?? false),
            'citi_receipt_no' => $data['citi_receipt_no'] ?? null,
            'purchase_date' => $data['purchase_date'] ?? null,
            // An installation done by this job is by definition installed by the shop.
            'installed_by_shop' => $isInstall ? true : (bool) ($data['installed_by_shop'] ?? false),
            'install_date' => $isInstall ? CarbonImmutable::today() : ($data['install_date'] ?? null),
        ]);
    }

    private function reportFields(array $data): array
    {
        $method = isset($data['payment_method']) ? PaymentMethod::tryFrom($data['payment_method']) : null;

        return [
            'findings' => $data['findings'] ?? null,
            'work_done' => $data['work_done'] ?? null,
            'assessed_price' => $data['assessed_price'] ?? null,
            'payment_method' => $method,
            'amount_paid' => $data['amount_paid'] ?? null,
            'payment_reference' => $method === PaymentMethod::Gcash ? ($data['payment_reference'] ?? null) : null,
        ];
    }
}
