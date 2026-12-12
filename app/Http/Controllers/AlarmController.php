<?php

namespace App\Http\Controllers;

use App\Enums\AlarmResponse;
use App\Enums\UserRole;
use App\Exceptions\BookingActionException;
use App\Http\Requests\AnswerAlarmRequest;
use App\Models\Booking;
use App\Models\Reminder;
use App\Models\User;
use App\Services\AlarmService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** S8 Job Alarm: the screen a job alarm opens, and the answers to it. */
class AlarmController extends Controller
{
    public function __construct(private readonly AlarmService $alarms) {}

    public function show(Request $request, Reminder $reminder): View
    {
        $booking = $reminder->booking;
        abort_unless($this->alarms->canAnswer($request->user(), $booking), 403);

        $booking->load(['customer', 'area', 'barangay', 'services', 'technicians:user_id,full_name', 'reminders.user:user_id,full_name']);

        return view('alarms.show', [
            'reminder' => $reminder,
            'booking' => $booking,
            'state' => $this->alarms->stateFor($booking),
            'staff' => $request->user()->isAdmin()
                ? User::active()->whereIn('role', [UserRole::Technician, UserRole::Admin])->orderBy('role')->orderBy('full_name')->get(['user_id', 'full_name', 'role'])
                : collect(),
        ]);
    }

    /**
     * A job alarm the phone rang by itself (a backup alarm, when the server's did not arrive):
     * opens this job time's alarm page, or the job when it no longer needs an answer.
     */
    public function forJob(Request $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->alarms->canAnswer($user, $booking), 403);

        $reminder = $this->alarms->reminderFor($booking, $user);

        return $reminder !== null
            ? redirect()->route('alarms.show', $reminder)
            : redirect()->route($user->isAdmin() ? 'admin.bookings.show' : 'tech.jobs.show', $booking);
    }

    public function answer(AnswerAlarmRequest $request, Reminder $reminder): RedirectResponse
    {
        // Authorization: AnswerAlarmRequest::authorize().
        $this->alarms->answer($reminder->booking, $request->user(), $request->response(), $request->details());

        return redirect()->route('alarms.show', $reminder)->with('status', match ($request->response()) {
            AlarmResponse::OnIt => __('Thanks. The alarm is off for this job.'),
            AlarmResponse::Delay => __('Job moved. Tell the customer the new time by call or Messenger.'),
            AlarmResponse::SendTech => __('Technician sent. They see the job on their phone.'),
        });
    }

    /**
     * "On it" tapped on the notification itself. The link was signed for this one alarm and
     * expires (see AlarmService::message), so it needs no login and works from the lock screen.
     */
    public function quick(Reminder $reminder): JsonResponse
    {
        try {
            $this->alarms->answer($reminder->booking, $reminder->user, AlarmResponse::OnIt);
        } catch (BookingActionException) {
            // Already started, finished or cancelled: nothing left to answer.
        }

        return response()->json(['ok' => true]);
    }
}
