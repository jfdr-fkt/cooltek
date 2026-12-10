<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\DayLevel;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ServiceType;
use App\Services\AvailabilityService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * S5 Booking Requests: pending requests and the waiting list, oldest first
 * (the order they were received), each with a warning when the day asked for is full or not available.
 */
class RequestController extends Controller
{
    public function index(Request $request, AvailabilityService $availability): View
    {
        $tab = $request->query('tab') === 'waitlist' ? 'waitlist' : 'pending';
        $status = $tab === 'waitlist' ? BookingStatus::Waitlisted : BookingStatus::Pending;

        $requests = Booking::query()
            ->with(['customer:customer_id,full_name', 'services', 'area:area_id,area_name'])
            ->status($status)
            ->orderBy('created_at')
            ->orderBy('booking_id')
            ->paginate(15)
            ->withQueryString();

        // One availability calculation for all days on this page (no query per card). Each request
        // is tagged when its day is Full or Not available for any of its services.
        $levels = [];
        if ($requests->isNotEmpty()) {
            $dates = $requests->getCollection()->map->preferred_date;
            $services = $requests->getCollection()->flatMap->services->unique('service_type_id')->values();
            $range = $availability->range($dates->min(), $dates->max(), $services);

            foreach ($requests as $booking) {
                $day = $booking->preferred_date->format('Y-m-d');
                $levels[$booking->booking_id] = DayLevel::worst(...$booking->services->map(
                    fn (ServiceType $service): DayLevel => $range[$service->service_type_id][$day]['level'],
                )->all());
            }
        }

        $counts = Booking::query()
            ->selectRaw('status, count(*) as total')
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::Waitlisted])
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('admin.requests.index', [
            'tab' => $tab,
            'requests' => $requests,
            'levels' => $levels,
            'pendingCount' => (int) ($counts[BookingStatus::Pending->value] ?? 0),
            'waitlistCount' => (int) ($counts[BookingStatus::Waitlisted->value] ?? 0),
        ]);
    }
}
