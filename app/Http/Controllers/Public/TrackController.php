<?php

namespace App\Http\Controllers\Public;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\TrackBookingRequest;
use App\Models\Booking;
use App\Services\BookingService;
use App\Support\PhoneNumber;
use App\Support\QrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Track Booking Status (use case). The customer needs both the reference code and
 * the mobile number. After a match, access is kept in the session only; the
 * booking number never appears in a URL.
 */
class TrackController extends Controller
{
    public function create(): View
    {
        return view('public.track.create');
    }

    public function lookup(TrackBookingRequest $request): RedirectResponse
    {
        $booking = Booking::query()
            ->where('reference_code', $request->validated('reference_code'))
            ->whereHas('customer', fn ($q) => $q->where('contact_hash', PhoneNumber::hash($request->validated('contact_number'))))
            ->first();

        if (! $booking) {
            // Same message whether the code or the number is wrong, so neither can be confirmed by guessing.
            return back()->withInput()->withErrors([
                'reference_code' => __('We could not find a booking with that code and mobile number.'),
            ]);
        }

        $request->session()->regenerate();
        $request->session()->put('tracked_booking_id', $booking->booking_id);

        return redirect()->route('track.show');
    }

    public function show(Request $request): View|RedirectResponse
    {
        $booking = $this->trackedBooking($request);

        if (! $booking) {
            return redirect()->route('track.create');
        }

        $booking->load(['services', 'area', 'technicians', 'unit.activeStickers']);

        // After the job: the aircon's QR code, to screenshot and scan when it is time to book again.
        $sticker = $booking->status === BookingStatus::Completed ? $booking->unit?->activeStickers->last() : null;

        return view('public.track.show', [
            'booking' => $booking,
            'unitUrl' => $sticker?->url(),
            'unitQr' => $sticker ? QrCode::inlineSvg($sticker->url(), __('QR code that opens the page of your aircon')) : null,
        ]);
    }

    public function cancel(Request $request, BookingService $bookings): RedirectResponse
    {
        $booking = $this->trackedBooking($request);

        if (! $booking) {
            return redirect()->route('track.create');
        }

        $data = $request->validate([
            'reason' => ['nullable', Rule::in(['schedule_changed', 'not_needed', 'found_other', 'other'])],
        ]);

        $reasons = [
            'schedule_changed' => 'Customer: my schedule changed',
            'not_needed' => 'Customer: service no longer needed',
            'found_other' => 'Customer: found another option',
            'other' => 'Customer: other reason',
        ];

        $bookings->cancel($booking, $reasons[$data['reason'] ?? 'other'], null);

        return redirect()->route('track.show')->with('status', __('Your booking was cancelled. No fee applies.'));
    }

    /** "I'm done" button: removes access from this device (useful on a shared phone). */
    public function forget(Request $request): RedirectResponse
    {
        $request->session()->forget(['tracked_booking_id', 'received_booking_id']);
        $request->session()->regenerate();

        return redirect()->route('home')->with('status', __('Your booking details were cleared from this device.'));
    }

    private function trackedBooking(Request $request): ?Booking
    {
        $id = $request->session()->get('tracked_booking_id');

        return $id ? Booking::find($id) : null;
    }
}
