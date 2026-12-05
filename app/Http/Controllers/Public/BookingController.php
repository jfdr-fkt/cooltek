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
use Carbon\CarbonImmutable;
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
        $areas = ServiceArea::active()->orderByDesc('servicing_covered')->orderBy('area_name')->get();

        $from = CarbonImmutable::tomorrow();
        $days = (int) config('cooltek.booking.days_ahead');

        return view('public.booking.create', [
            'services' => $services,
            'areas' => $areas,
            'calendar' => $availability->publicCalendar($from, $days, $services),
            'selectedService' => (int) old('service_type_id', $default),
        ]);
    }

    public function store(StoreBookingRequest $request, BookingService $bookings): RedirectResponse
    {
        $booking = $bookings->createRequest($request->bookingData(), BookingSource::Link);

        // The confirmation page and status page read the booking from the session,
        // so nobody can open someone else's booking by changing a number in the URL.
        $request->session()->regenerate();
        $request->session()->put('received_booking_id', $booking->booking_id);
        $request->session()->put('tracked_booking_id', $booking->booking_id);

        return redirect()->route('booking.received');
    }

    public function received(Request $request): View|RedirectResponse
    {
        $booking = Booking::with(['serviceType', 'area'])->find($request->session()->get('received_booking_id'));

        if (! $booking) {
            return redirect()->route('booking.create');
        }

        return view('public.booking.received', ['booking' => $booking]);
    }
}
