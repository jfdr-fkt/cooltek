<?php

namespace App\Http\Controllers\Public;

use App\Enums\BookingSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use App\Models\ServiceArea;
use App\Models\ServiceType;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Support\BookingWindow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** S1 Request a Booking and S2 Request Received (features F1, F2). No login. */
class BookingController extends Controller
{
    public function create(Request $request, AvailabilityService $availability): View
    {
        $services = ServiceType::active()->orderBy('service_type_id')->get();

        // "Book this" on the home page passes ?service=ID; anything unknown falls back to the first service.
        $requested = (int) $request->query('service');
        $default = $services->firstWhere('service_type_id', $requested)?->service_type_id ?? $services->first()?->service_type_id;
        $areas = ServiceArea::active()->with('barangays')->orderByDesc('servicing_covered')->orderBy('area_name')->get();

        // From tomorrow (the day after once it is past the 5 PM cut-off) up to two weeks ahead.
        $from = BookingWindow::firstDay();
        $days = (int) $from->diffInDays(BookingWindow::lastDay()) + 1;

        return view('public.booking.create', [
            'services' => $services,
            'areas' => $areas,
            'calendar' => $availability->publicCalendar($from, max(1, $days), $services),
            'selectedServices' => array_map('intval', (array) old('services', $default ? [$default] : [])),
            'pastCutoff' => BookingWindow::pastCutoff(),
            'scannedUnit' => StickerController::scannedUnit($request),
        ]);
    }

    public function store(StoreBookingRequest $request, BookingService $bookings): RedirectResponse
    {
        // Booked from an aircon's QR sticker: the request is put on that unit only if the number is the owner's.
        $booking = $bookings->createRequest($request->bookingData(), BookingSource::Link, unit: StickerController::scannedUnit($request));

        // The confirmation page and status page read the booking from the session,
        // so nobody can open someone else's booking by changing a number in the URL.
        $request->session()->forget(StickerController::SESSION_KEY);
        $request->session()->regenerate();
        $request->session()->put('received_booking_id', $booking->booking_id);
        $request->session()->put('tracked_booking_id', $booking->booking_id);

        return redirect()->route('booking.received');
    }

    public function received(Request $request): View|RedirectResponse
    {
        $booking = Booking::with(['services', 'area', 'barangay'])->find($request->session()->get('received_booking_id'));

        if (! $booking) {
            return redirect()->route('booking.create');
        }

        return view('public.booking.received', ['booking' => $booking]);
    }
}
