<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConfirmBookingRequest;
use App\Http\Requests\Admin\StoreManualBookingRequest;
use App\Models\Booking;
use App\Models\ServiceArea;
use App\Models\ServiceType;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Booking detail and decisions (F3): confirm, waitlist, decline, cancel, assign, reschedule. */
class BookingController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    public function show(Booking $booking, AvailabilityService $availability): View
    {
        $booking->load(['customer.area', 'customer.units', 'serviceType', 'area', 'technicians', 'confirmedBy', 'report', 'unit', 'warranties']);

        $day = $booking->scheduled_date ?? $booking->preferred_date;

        return view('admin.bookings.show', [
            'booking' => $booking,
            'dayInfo' => $availability->dayFor($booking->serviceType, $day, $booking->booking_id),
            'staff' => $this->assignableStaff(),
            'previousBookings' => $booking->customer->bookings()
                ->with('serviceType:service_type_id,type_name')
                ->whereKeyNot($booking->booking_id)
                ->latest('created_at')
                ->limit(5)
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.bookings.create', [
            'services' => ServiceType::active()->orderBy('service_type_id')->get(),
            'areas' => ServiceArea::active()->orderByDesc('servicing_covered')->orderBy('area_name')->get(),
        ]);
    }

    public function store(StoreManualBookingRequest $request): RedirectResponse
    {
        $booking = $this->bookings->createRequest(
            $request->bookingData(),
            BookingSource::from($request->validated('source')),
            $request->user(),
        );

        return redirect()->route('admin.bookings.show', $booking)
            ->with('status', "Saved as {$booking->status->label()} with code {$booking->reference_code}. Confirm it to put it on the schedule.");
    }

    public function confirm(ConfirmBookingRequest $request, Booking $booking): RedirectResponse
    {
        $this->bookings->confirm(
            $booking,
            $request->validated('scheduled_date'),
            $request->validated('scheduled_time'),
            $request->validated('technician_id'),
            $request->user(),
            $request->boolean('override'),
        );

        return redirect()->route('admin.bookings.show', $booking)
            ->with('status', 'Booking confirmed. Tell the customer the date and time by call or Messenger.');
    }

    public function reschedule(ConfirmBookingRequest $request, Booking $booking): RedirectResponse
    {
        $this->bookings->reschedule(
            $booking,
            $request->validated('scheduled_date'),
            $request->validated('scheduled_time'),
            $request->user(),
            $request->boolean('override'),
        );

        return redirect()->route('admin.bookings.show', $booking)
            ->with('status', 'Schedule changed. Tell the customer the new date and time.');
    }

    public function assign(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate([
            'technician_id' => ['required', 'integer', Rule::exists('users', 'user_id')->where('status', 'active')],
        ]);

        $this->bookings->assign($booking, (int) $data['technician_id'], $request->user());

        return back()->with('status', "Technician assigned to {$booking->reference_code}.");
    }

    public function waitlist(Request $request, Booking $booking): RedirectResponse
    {
        $this->bookings->waitlist($booking, $request->user());

        return redirect()->route('admin.requests.index', ['tab' => 'waitlist'])
            ->with('status', "{$booking->reference_code} moved to the waiting list.");
    }

    public function decline(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $this->bookings->decline($booking, $data['reason'], $request->user());

        return redirect()->route('admin.requests.index')
            ->with('status', "{$booking->reference_code} declined. Let the customer know by call or Messenger.");
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $this->bookings->cancel($booking, $data['reason'], $request->user());

        $nextWaiting = Booking::status(BookingStatus::Waitlisted)
            ->where('service_type_id', $booking->service_type_id)
            ->orderBy('created_at')
            ->first();

        $message = "{$booking->reference_code} cancelled. No fee applies.";
        if ($nextWaiting) {
            $message .= " Next on the waiting list: {$nextWaiting->reference_code}.";
        }

        return redirect()->route('admin.bookings.show', $booking)->with('status', $message);
    }

    private function assignableStaff()
    {
        return User::active()->orderByRaw("case when role = 'technician' then 0 else 1 end")->orderBy('full_name')
            ->get(['user_id', 'full_name', 'role']);
    }

    /** Used by the schedule page too. */
    public static function defaultTime(): string
    {
        return CarbonImmutable::now()->addHour()->startOfHour()->format('H:i');
    }
}
