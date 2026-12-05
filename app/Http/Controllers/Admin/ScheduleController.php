<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ServiceType;
use App\Models\User;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** S6 Schedule and Assignment: busy level of a day and technician assignment. */
class ScheduleController extends Controller
{
    public function __invoke(Request $request, AvailabilityService $availability): View
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);

        $day = $request->filled('date') ? CarbonImmutable::parse($request->query('date')) : CarbonImmutable::today();
        $services = ServiceType::active()->orderBy('service_type_id')->get();

        $jobs = Booking::query()
            ->with(['customer:customer_id,full_name', 'serviceType:service_type_id,type_name', 'area:area_id,area_name', 'technicians:user_id,full_name'])
            ->status(...BookingStatus::onAgenda())
            ->onDate($day)
            ->agendaOrder()
            ->get();

        $weekStart = $day->startOfWeek(CarbonImmutable::MONDAY);

        return view('admin.schedule', [
            'day' => $day,
            'jobs' => $jobs,
            'services' => $services,
            'dayLevels' => $availability->range($day, $day, $services),
            'week' => $availability->range($weekStart, $weekStart->addDays(6), $services),
            'weekStart' => $weekStart,
            'staff' => User::active()->orderByRaw("case when role = 'technician' then 0 else 1 end")->orderBy('full_name')->get(['user_id', 'full_name', 'role']),
        ]);
    }
}
