<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\FollowupStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Followup;
use App\Models\ServiceType;
use App\Services\AlarmService;
use App\Services\AvailabilityService;
use App\Services\FollowupService;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

/** S7 Today's Agenda (administrator home). */
class TodayController extends Controller
{
    public function __invoke(AvailabilityService $availability, AlarmService $alarms, FollowupService $followups, ReportService $reports): View
    {
        $followups->refresh();
        $today = CarbonImmutable::today();
        $services = ServiceType::active()->orderBy('service_type_id')->get();

        $jobs = Booking::query()
            ->with(['customer:customer_id,full_name', 'services', 'area:area_id,area_name', 'technicians:user_id,full_name', 'reminders.user:user_id,full_name'])
            ->status(...BookingStatus::onAgenda())
            ->onDate($today)
            ->agendaOrder()
            ->get();

        $counts = Booking::query()
            ->selectRaw('status, count(*) as total')
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::Waitlisted])
            ->groupBy('status')
            ->pluck('total', 'status');

        // Where each job's alarm stands (S7 "alarm status"); the unanswered ones get a banner.
        $alarmStates = $jobs->mapWithKeys(fn (Booking $job): array => [$job->booking_id => $alarms->stateFor($job)]);
        $ringing = $jobs->filter(fn (Booking $job): bool => ($alarmStates[$job->booking_id]['tone'] ?? null) === 'ringing');

        return view('admin.today', [
            'today' => $today,
            'jobs' => $jobs,
            'alarmStates' => $alarmStates,
            'ringing' => $ringing->values(),
            'callsToMake' => Followup::query()->where('status', FollowupStatus::Pending)->count(),
            'month' => $reports->build($today->startOfMonth(), $today),
            'pendingCount' => (int) ($counts[BookingStatus::Pending->value] ?? 0),
            'waitlistCount' => (int) ($counts[BookingStatus::Waitlisted->value] ?? 0),
            'unassignedCount' => $jobs->where('status', BookingStatus::Confirmed)->count(),
            'services' => $services,
            'levels' => $availability->range($today, $today, $services),
        ]);
    }
}
