<?php

namespace App\Services;

use App\Enums\AlarmResponse;
use App\Enums\BookingStatus;
use App\Enums\RecordStatus;
use App\Enums\ReminderStatus;
use App\Enums\UserRole;
use App\Exceptions\BookingActionException;
use App\Models\Booking;
use App\Models\Reminder;
use App\Models\User;
use App\Support\NameMask;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Job alarms (feature F4, Table 5.2 "Job alarm"): a set time before each scheduled job, the
 * administrators and the job's crew get a phone alarm. It repeats until someone answers: On it,
 * Delay (a new time and a note, so the customer can be told) or Send a technician. An answer stops
 * the alarms for that job time; a delayed job rings again before its new time.
 *
 * Runs every minute (cooltek:ring-alarms). Alarms reach a phone through the browser (Web Push) or
 * the Cooltek Staff Android app (Firebase), which rings like an alarm clock. Without either, an
 * alarm still shows on the dashboard.
 */
class AlarmService
{
    /** Jobs that still need someone to go. A started, finished or cancelled job no longer rings. */
    private const RINGING = [BookingStatus::Confirmed, BookingStatus::Scheduled, BookingStatus::Delayed];

    public function __construct(
        private readonly PushSender $push,
        private readonly AppPushSender $staffApp,
        private readonly BookingService $bookings,
    ) {}

    /** Ring every job whose alarm is due now; returns the number of alarms created. */
    public function ringDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        $jobs = Booking::query()
            ->status(...self::RINGING)
            ->whereNotNull('scheduled_time')
            ->whereBetween('scheduled_date', [$now->subDay()->toDateString(), $now->addDay()->toDateString()])
            ->with(['area:area_id,area_name', 'customer:customer_id,full_name', 'services', 'technicians', 'reminders'])
            ->get()
            ->filter(fn (Booking $booking): bool => $this->isDue($booking, $now));

        if ($jobs->isEmpty()) {
            return 0;
        }

        $admins = User::query()->where('role', UserRole::Admin)->where('status', RecordStatus::Active)->get();
        $count = 0;

        foreach ($jobs as $booking) {
            foreach ($this->recipients($booking, $admins) as $user) {
                $this->ring($booking, $user, $now);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Due: inside the window (from lead_minutes before the job until give_up_minutes after it),
     * nobody has answered for this job time, and the last alarm is repeat_minutes old or more.
     * Needs the booking's reminders loaded.
     */
    public function isDue(Booking $booking, CarbonImmutable $now): bool
    {
        $start = $booking->startsAt();

        if ($start === null || ! in_array($booking->status, self::RINGING, true)) {
            return false;
        }

        if ($now->lt($start->subMinutes((int) config('cooltek.alarms.lead_minutes')))
            || $now->gt($start->addMinutes((int) config('cooltek.alarms.give_up_minutes')))) {
            return false;
        }

        $thisTime = $this->remindersFor($booking, $start);

        if ($thisTime->contains(fn (Reminder $reminder): bool => $reminder->status === ReminderStatus::Acknowledged)) {
            return false;
        }

        $last = $thisTime->max('remind_at');

        // Whole minutes, so a run a few seconds late still repeats on time.
        return $last === null
            || $last->copy()->startOfMinute()->lte($now->startOfMinute()->subMinutes((int) config('cooltek.alarms.repeat_minutes')));
    }

    /**
     * Someone answered. Every open alarm of this job time is closed with the answer, then the
     * answer takes effect: Delay moves the job to a later time, Send a technician changes the crew.
     *
     * @param  array{time?: string, note?: string, technician_ids?: list<int>}  $details
     */
    public function answer(Booking $booking, User $user, AlarmResponse $response, array $details = []): void
    {
        DB::transaction(function () use ($booking, $user, $response, $details) {
            $booking = Booking::query()->with('technicians')->lockForUpdate()->findOrFail($booking->booking_id);
            $start = $booking->startsAt();

            if ($start === null || ! in_array($booking->status, self::RINGING, true)) {
                throw new BookingActionException('This job no longer needs an answer.');
            }

            $now = CarbonImmutable::now();
            $thisTime = Reminder::query()->where('booking_id', $booking->booking_id)->where('job_starts_at', $start);

            // The answer goes on this person's own alarms (made now if none rang for them yet)...
            $own = (clone $thisTime)->where('user_id', $user->user_id)
                ->update(['status' => ReminderStatus::Acknowledged->value, 'response' => $response->value, 'responded_at' => $now]);

            if ($own === 0) {
                Reminder::create([
                    'booking_id' => $booking->booking_id,
                    'user_id' => $user->user_id,
                    'job_starts_at' => $start,
                    'remind_at' => $now,
                    'status' => ReminderStatus::Acknowledged,
                    'response' => $response,
                    'responded_at' => $now,
                ]);
            }

            // ...and everyone else's stop too, closed without an answer of their own.
            $closed = (clone $thisTime)->where('user_id', '!=', $user->user_id)
                ->where('status', '!=', ReminderStatus::Acknowledged->value)
                ->update(['status' => ReminderStatus::Acknowledged->value, 'responded_at' => $now]);

            $log = ['response' => $response, 'job_starts_at' => $start, 'alarms_closed' => $closed];

            if ($response === AlarmResponse::Delay) {
                $log['new_time'] = $this->delay($booking, (string) ($details['time'] ?? ''), (string) ($details['note'] ?? ''), $user);
            }

            if ($response === AlarmResponse::SendTech) {
                $before = $booking->technicians->pluck('user_id')->all();
                $this->bookings->assign($booking, $details['technician_ids'] ?? [], $user);
                $added = array_diff(array_map('intval', $details['technician_ids'] ?? []), $before);
                $log['technicians_added'] = array_values($added);
                DB::afterCommit(fn () => $this->tellNewCrew($booking->fresh(['area', 'services']), $added));
            }

            ActivityLogger::log('alarm.answered', 'jobs', $booking->booking_id, null, $log, $user);

            // Phones still ringing for this job time stop, wherever the answer came from.
            $rang = (clone $thisTime)->distinct()->pluck('user_id')->all();
            DB::afterCommit(fn () => $this->silence($rang, 'job-'.$booking->booking_id));
        });
    }

    /** Can this person answer this job's alarm? Administrators always; a technician on the crew. */
    public function canAnswer(User $user, Booking $booking): bool
    {
        return $user->isAdmin() || $booking->isAssignedTo($user);
    }

    /**
     * For the agenda: where this job's alarm stands, or null when it has not rung.
     * Needs the booking's reminders (with their users) loaded.
     *
     * @return array{label: string, tone: 'ringing'|'answered'}|null
     */
    public function stateFor(Booking $booking): ?array
    {
        $start = $booking->startsAt();
        $thisTime = $start ? $this->remindersFor($booking, $start) : collect();

        if ($thisTime->isEmpty()) {
            return null;
        }

        $answer = $thisTime->filter(fn (Reminder $reminder): bool => $reminder->response !== null)->sortBy('responded_at')->first();

        if ($answer) {
            return ['label' => $answer->response->label().' · '.$answer->user?->firstName(), 'tone' => 'answered'];
        }

        return ['label' => 'Alarm rang · no answer yet', 'tone' => 'ringing'];
    }

    /** A test alarm for this person's phones ('sent', 'expired', 'failed' or 'none' without a phone). */
    public function test(User $user): string
    {
        return $this->deliver($user, [
            'title' => 'Cooltek alarms work on this phone',
            'body' => 'This is how a job alarm looks. Real ones ring '.config('cooltek.alarms.lead_minutes').' minutes before each job.',
            'url' => route('alarms.edit'),
            'tag' => 'test',
            'alarm' => true,
        ]);
    }

    /**
     * Administrators and the job's crew, each once, active accounts only.
     *
     * @param  Collection<int, User>  $admins
     * @return Collection<int, User>
     */
    private function recipients(Booking $booking, Collection $admins): Collection
    {
        return $admins
            ->merge($booking->technicians->filter(fn (User $user): bool => $user->status === RecordStatus::Active))
            ->unique('user_id')
            ->values();
    }

    private function ring(Booking $booking, User $user, CarbonImmutable $now): void
    {
        $reminder = Reminder::create([
            'booking_id' => $booking->booking_id,
            'user_id' => $user->user_id,
            'job_starts_at' => $booking->startsAt(),
            'remind_at' => $now,
            'status' => ReminderStatus::Pending,
        ]);

        if ($this->deliver($user, $this->message($booking, $reminder)) === 'sent') {
            $reminder->update(['status' => ReminderStatus::Sent]);
        }
    }

    /**
     * Send to each phone this person set up: the browser's (Web Push) and the staff app's
     * (Firebase). A phone that no longer accepts messages is forgotten.
     *
     * @param  array{title: string, body: string, url: string, tag?: string, alarm?: bool, actions?: list<array{action: string, title: string}>, onItUrl?: string}  $message
     * @return 'sent'|'expired'|'failed'|'none' sent when any phone got it; none without a phone
     */
    private function deliver(User $user, array $message): string
    {
        $outcomes = [];
        $subscription = $user->pushSubscription();

        if ($subscription !== null) {
            $outcomes[] = $outcome = $this->push->isConfigured() ? $this->push->send($subscription, $message) : 'failed';

            if ($outcome === 'expired') {
                $user->forceFill(['push_subscription' => null])->save();
            }
        }

        $token = $user->appPushToken();

        if ($token !== null) {
            $outcomes[] = $outcome = $this->staffApp->isConfigured() ? $this->staffApp->send($token, $message) : 'failed';

            if ($outcome === 'expired') {
                $user->forgetAppPushToken();
            }
        }

        foreach (['sent', 'failed', 'expired'] as $outcome) {
            if (in_array($outcome, $outcomes, true)) {
                return $outcome;
            }
        }

        return 'none';
    }

    /**
     * Someone answered: the staff app stops ringing on these people's phones. (A browser cannot
     * be told to stop; its notification is short and the next repeat no longer comes.)
     *
     * @param  list<int>  $userIds
     */
    private function silence(array $userIds, string $tag): void
    {
        if ($userIds === [] || ! $this->staffApp->isConfigured()) {
            return;
        }

        foreach (User::query()->whereKey($userIds)->whereNotNull('app_push_token_hash')->get() as $user) {
            if ($this->staffApp->send((string) $user->appPushToken(), ['type' => 'stop', 'tag' => $tag]) === 'expired') {
                $user->forgetAppPushToken();
            }
        }
    }

    /**
     * What the phone shows. A lock screen can be seen by others, so the customer's name is masked
     * and no address is shown; the alarm page (after unlocking) has the details.
     *
     * @return array{title: string, body: string, url: string, tag: string, alarm: true, actions: list<array{action: string, title: string}>, onItUrl: string}
     */
    private function message(Booking $booking, Reminder $reminder): array
    {
        return [
            'title' => 'Job at '.$booking->timeLabel().' · '.$booking->area->area_name,
            'body' => $booking->services->pluck('type_name')->join(' + ').' for '.NameMask::mask($booking->customer->full_name).'. Is someone on it?',
            'url' => route('alarms.show', $reminder),
            // One notification per job: each repeat replaces the last instead of piling up.
            'tag' => 'job-'.$booking->booking_id,
            // Rings as an alarm: long vibration, and a loud siren on any Cooltek page open on screen.
            'alarm' => true,
            'actions' => [
                ['action' => 'on-it', 'title' => 'On it'],
                ['action' => 'open', 'title' => 'Delay or send someone'],
            ],
            // "On it" straight from the notification: a signed link for this alarm only, valid 3 hours.
            'onItUrl' => URL::temporarySignedRoute('alarms.quick', now()->addHours(3), ['reminder' => $reminder->reminder_id]),
        ];
    }

    /** Move the job to a later time the same day; the note says why (to tell the customer). */
    private function delay(Booking $booking, string $time, string $note, User $user): string
    {
        $old = $booking->scheduled_time;

        if ($time === '' || $time <= $old) {
            throw new BookingActionException('Pick a time later than '.$booking->timeLabel().'.');
        }

        $booking->scheduled_time = $time;

        if ($booking->status !== BookingStatus::Delayed) {
            $this->bookings->transition($booking, BookingStatus::Delayed);
        }

        $booking->admin_note = mb_substr('Delayed to '.$booking->timeLabel().' ('.$user->firstName().'): '.$note, 0, 255);
        $booking->save();

        ActivityLogger::log('booking.delayed', 'bookings', $booking->booking_id, ['scheduled_time' => $old], ['scheduled_time' => $time], $user);

        return $time;
    }

    /** Technicians just sent to a job hear about it on their phone. */
    private function tellNewCrew(Booking $booking, array $userIds): void
    {
        foreach (User::query()->whereKey($userIds)->get() as $user) {
            $this->deliver($user, [
                'title' => 'You were sent to a job at '.$booking->timeLabel(),
                'body' => $booking->services->pluck('type_name')->join(' + ').' in '.$booking->area->area_name.'. Open it for the address.',
                'url' => route('tech.jobs.show', $booking),
                'tag' => 'sent-'.$booking->booking_id,
            ]);
        }
    }

    /** @return Collection<int, Reminder> */
    private function remindersFor(Booking $booking, CarbonImmutable $start): Collection
    {
        return $booking->reminders->filter(
            fn (Reminder $reminder): bool => $reminder->job_starts_at?->format('Y-m-d H:i') === $start->format('Y-m-d H:i'),
        );
    }
}
