<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ServiceType;
use App\Services\AvailabilityService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * S5 Booking Requests: pending requests and the waiting list, oldest first
 * (the order they were received), each with the busy level of the day asked for.
 */
class RequestController extends Controller
{
    public function index(Request $request, AvailabilityService $availability): View
    {
        $tab = $request->query('tab') === 'waitlist' ? 'waitlist' : 'pending';
        $status = $tab === 'waitlist' ? BookingStatus::Waitlisted : BookingStatus::Pending;

        $requests = Booking::query()
            ->with(['customer:customer_id,full_name', 'serviceType', 'area:area_id,area_name'])
            ->status($status)
            ->orderBy('created_at')
            ->orderBy('booking_id')
            ->paginate(15)
            ->withQueryString();

        // One availability calculation for all days on this page (no query per card).
        $levels = [];
        if ($requests->isNotEmpty()) {
            $dates = $requests->getCollection()->map->preferred_date;
            $services = ServiceType::whereIn('service_type_id', $requests->getCollection()->pluck('service_type_id')->unique())->get();
            $levels = $availability->range($dates->min(), $dates->max(), $services);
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
