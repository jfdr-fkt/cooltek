<?php

namespace App\Http\Controllers\Public;

use App\Enums\BookingStatus;
use App\Enums\WarrantyStatus;
use App\Http\Controllers\Controller;
use App\Models\AcUnit;
use App\Models\ServiceType;
use App\Models\UnitSticker;
use App\Models\Warranty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The page a QR sticker on an aircon opens. It shows the unit and its record (services, warranty)
 * but never a name, number or address, as anyone near the aircon can scan it. "Book" remembers the
 * unit in the session; the request is put on the unit only if the mobile number typed is the
 * owner's, and the customer sees the same thing either way, so the page cannot test phone numbers.
 */
class StickerController extends Controller
{
    /** Session key: the sticker scanned before opening the booking page. */
    public const SESSION_KEY = 'booking_sticker_id';

    public function show(string $code): View
    {
        $sticker = UnitSticker::findActive($code) ?? abort(404);
        $unit = $sticker->unit;

        return view('public.stickers.show', [
            'sticker' => $sticker,
            'unit' => $unit,
            'visits' => $unit?->bookings()
                ->status(BookingStatus::Completed)
                ->with('services')
                ->orderByDesc('scheduled_date')
                ->orderByDesc('booking_id')
                ->limit(3)
                ->get() ?? collect(),
            'warranties' => $unit?->warranties()
                ->where('status', WarrantyStatus::Active)
                ->orderBy('end_date')
                ->get()
                ->filter(fn (Warranty $warranty): bool => $warranty->currentStatus() === WarrantyStatus::Active) ?? collect(),
            // Booking this aircon again means cleaning or repairing it; installation is for new units.
            'services' => ServiceType::active()->orderBy('service_type_id')->get()->reject->isInstallation(),
        ]);
    }

    public function book(Request $request, string $code): RedirectResponse
    {
        $sticker = UnitSticker::findActive($code) ?? abort(404);

        if ($sticker->unit_id !== null) {
            $request->session()->put(self::SESSION_KEY, $sticker->sticker_id);
        }

        // The booking page checks the service itself; anything unknown falls back to the first one.
        return redirect()->route('booking.create', array_filter(['service' => $request->integer('service')]));
    }

    /** "Not this aircon": book without it. */
    public function forget(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('booking.create');
    }

    /** The unit of the sticker scanned in this session, while its code still works. */
    public static function scannedUnit(Request $request): ?AcUnit
    {
        $id = $request->session()->get(self::SESSION_KEY);

        if (! is_int($id)) {
            return null;
        }

        return UnitSticker::query()->active()->whereNotNull('unit_id')->with('unit')->find($id)?->unit;
    }
}
