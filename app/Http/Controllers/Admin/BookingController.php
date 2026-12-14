<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConfirmBookingRequest;
use App\Http\Requests\Admin\SetBookingPinRequest;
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
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Booking detail and decisions (F3): confirm, waitlist, decline, cancel, assign, reschedule, and the map pin. */
class BookingController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    public function show(Booking $booking, AvailabilityService $availability): View
    {
        $booking->load(['customer.area', 'customer.units', 'services', 'area', 'barangay', 'technicians', 'confirmedBy', 'report', 'unit.activeStickers', 'warranties']);

        $day = $booking->scheduled_date ?? $booking->preferred_date;

        return view('admin.bookings.show', [
            'booking' => $booking,
            'dayInfos' => $availability->daysFor($booking->services, $day, $booking->booking_id),
            'staff' => $this->assignableStaff(),
            'previousBookings' => $booking->customer->bookings()
                ->with('services')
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
            'areas' => ServiceArea::active()->with('barangays')->orderByDesc('servicing_covered')->orderBy('area_name')->get(),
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
            ->with('status', __('Saved as :status with code :code. Confirm it to put it on the schedule.', ['status' => $booking->status->label(), 'code' => $booking->reference_code]));
    }

    public function confirm(ConfirmBookingRequest $request, Booking $booking): RedirectResponse
    {
        $this->bookings->confirm(
            $booking,
            $request->validated('scheduled_date'),
            $request->validated('scheduled_time'),
            $request->technicianIds(),
            $request->user(),
            $request->boolean('override'),
        );

        return redirect()->route('admin.bookings.show', $booking)
            ->with('status', __('Booking confirmed. Tell the customer the date and time by call or Messenger.'));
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
            ->with('status', __('Schedule changed. Tell the customer the new date and time.'));
    }

    public function assign(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate(ConfirmBookingRequest::crewRules(required: true), ConfirmBookingRequest::crewMessages());

        $crew = array_map('intval', $data['technician_ids']);

        try {
            $this->bookings->assign($booking, $crew, $request->user(), $request->boolean('override'));
        } catch (ValidationException $clash) {
            // Someone already has a job then: the booking's own page explains it and has the "Assign anyway" tick.
            return redirect()->route('admin.bookings.show', $booking)->withErrors($clash->errors())->withInput();
        }

        return back()->with('status', trans_choice('Technician assigned to :code.|:count technicians assigned to :code.', count($crew), ['code' => $booking->reference_code]));
    }

    public function pin(SetBookingPinRequest $request, Booking $booking): RedirectResponse
    {
        $pin = $request->pin();
        $this->bookings->setPin($booking, $pin, $request->user());

        return redirect()->route('admin.bookings.show', $booking)
            ->with('status', $pin ? __('Map pin saved. Map and Directions now open the exact place.') : __('Map pin removed.'));
    }

    public function waitlist(Request $request, Booking $booking): RedirectResponse
    {
        $this->bookings->waitlist($booking, $request->user());

        return redirect()->route('admin.requests.index', ['tab' => 'waitlist'])
            ->with('status', __(':code moved to the waiting list.', ['code' => $booking->reference_code]));
    }

    public function decline(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $this->bookings->decline($booking, $data['reason'], $request->user());

        return redirect()->route('admin.requests.index')
            ->with('status', __(':code declined. Let the customer know by call or Messenger.', ['code' => $booking->reference_code]));
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $this->bookings->cancel($booking, $data['reason'], $request->user());

        // The freed place goes to the longest-waiting request that shares a service with this one.
        $nextWaiting = Booking::status(BookingStatus::Waitlisted)
            ->whereHas('services', fn ($query) => $query->whereKey($booking->services()->pluck('service_types.service_type_id')))
            ->orderBy('created_at')
            ->orderBy('booking_id')
            ->first();

        $message = __(':code cancelled. No fee applies.', ['code' => $booking->reference_code]);
        if ($nextWaiting) {
            $message .= ' '.__('Next on the waiting list: :code.', ['code' => $nextWaiting->reference_code]);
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
