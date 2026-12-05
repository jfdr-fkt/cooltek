<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ServiceType;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

/** S7 Today's Agenda (administrator home). */
class TodayController extends Controller
{
    public function __invoke(AvailabilityService $availability): View
    {
        $today = CarbonImmutable::today();
        $services = ServiceType::active()->orderBy('service_type_id')->get();

        $jobs = Booking::query()
            ->with(['customer:customer_id,full_name', 'serviceType:service_type_id,type_name', 'area:area_id,area_name', 'technicians:user_id,full_name'])
            ->status(...BookingStatus::onAgenda())
            ->onDate($today)
            ->agendaOrder()
            ->get();

        $counts = Booking::query()
            ->selectRaw('status, count(*) as total')
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::Waitlisted])
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('admin.today', [
            'today' => $today,
            'jobs' => $jobs,
            'pendingCount' => (int) ($counts[BookingStatus::Pending->value] ?? 0),
            'waitlistCount' => (int) ($counts[BookingStatus::Waitlisted->value] ?? 0),
            'unassignedCount' => $jobs->where('status', BookingStatus::Confirmed)->count(),
            'services' => $services,
            'levels' => $availability->range($today, $today, $services),
        ]);
    }
}
