<?php

namespace App\Http\Controllers\Tech;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tech\JobReportRequest;
use App\Models\Booking;
use App\Services\BookingService;
use App\Services\JobReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * S9 My Jobs and S10 Job Report and Payment (feature F5).
 * Every action checks the BookingPolicy: only the assigned staff member can work on a job.
 */
class JobController extends Controller
{
    public function index(Request $request): View
    {
        $today = CarbonImmutable::today();
        $user = $request->user();

        $base = fn () => $user->assignedBookings()
            ->with(['customer:customer_id,full_name', 'services', 'area:area_id,area_name']);

        return view('tech.jobs.index', [
            'today' => $today,
            'todayJobs' => $base()->status(...BookingStatus::onAgenda())->onDate($today)->agendaOrder()->get(),
            'upcoming' => $base()->status(...BookingStatus::open())
                ->where('scheduled_date', '>', $today->format('Y-m-d'))
                ->orderBy('scheduled_date')->agendaOrder()->limit(20)->get(),
            'overdue' => $base()->status(...BookingStatus::open())
                ->where('scheduled_date', '<', $today->format('Y-m-d'))
                ->orderBy('scheduled_date')->get(),
        ]);
    }

    public function show(Request $request, Booking $booking): View
    {
        $this->authorize('view', $booking);

        $booking->load(['customer.units', 'services', 'area', 'barangay', 'technicians:user_id,full_name', 'report', 'unit.activeStickers', 'warranties']);

        return view('tech.jobs.show', [
            'booking' => $booking,
            'canWork' => $request->user()->can('work', $booking),
        ]);
    }

    public function start(Request $request, Booking $booking, BookingService $bookings): RedirectResponse
    {
        $this->authorize('work', $booking);

        $bookings->start($booking, $request->user());

        return redirect()->route('tech.jobs.show', $booking)->with('status', __('Job started. Fill in the report when you finish.'));
    }

    public function report(JobReportRequest $request, Booking $booking, JobReportService $reports): RedirectResponse
    {
        // Authorization: JobReportRequest::authorize() checks the "work" policy.
        if ($request->completing()) {
            $reports->complete($booking, $request->validated(), $request->user());

            return redirect()->route('tech.jobs.index')
                ->with('status', __(':code completed. The 3-month shop warranty has started.', ['code' => $booking->reference_code]));
        }

        $reports->saveDraft($booking, $request->validated(), $request->user());

        return redirect()->route('tech.jobs.show', $booking)->with('status', __('Draft saved.'));
    }

    /** The customer backed out on site (no fee). */
    public function cancel(Request $request, Booking $booking, BookingService $bookings): RedirectResponse
    {
        $this->authorize('work', $booking);

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $bookings->cancel($booking, 'On site: '.$data['reason'], $request->user());

        return redirect()->route('tech.jobs.index')->with('status', __(':code cancelled. No fee applies.', ['code' => $booking->reference_code]));
    }
}
