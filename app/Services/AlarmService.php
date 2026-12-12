<?php

namespace App\Services;

use App\Enums\AlarmResponse;
use App\Enums\BookingSource;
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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Traits\Localizable;

/**
 * Job alarms (feature F4, Table 5.2 "Job alarm"): a set time before each scheduled job, the
 * administrators and the job's crew get a phone alarm. It repeats until someone answers: On it,
 * Delay (a new time and a note, so the customer can be told) or Send a technician. An answer stops
 * the alarms for that job time; a delayed job rings again before its new time.
 *
 * Runs every minute (cooltek:ring-alarms). Alarms reach a phone through the browser (Web Push) or
 * the Cooltek Staff Android app (Firebase), which rings like an alarm clock. Without either, an
 * alarm still shows on the dashboard.
 *
 * The app also keeps the coming alarms on the phone (backup alarms, scheduleFor): if the server's
 * alarm does not arrive (no signal, or the free server asleep), the phone rings by itself.
 *
 * Once someone is on a job, the crew's phones show it as a Live Update (updateLive): on Android 16,
 * a chip at the top of the screen, or the phone's island where its maker supports them.
 *
 * The same phones also hear about customers' new booking requests (tellAdminsAboutNewRequests):
 * administrators only, as a plain notification that does not ring.
 */
class AlarmService
{
    use Localizable;

    /** Jobs that still need someone to go. A started, finished or cancelled job no longer rings. */
    private const RINGING = [BookingStatus::Confirmed, BookingStatus::Scheduled, BookingStatus::Delayed];

    /** How many coming alarms a phone keeps, and how far ahead (a Firebase message holds about 4 KB). */
    private const BACKUP_COUNT = 10;

    private const BACKUP_HOURS = 36;

    /**
     * A job stays on a phone's list this long after its first ring, so the phone does not drop its
     * backup before the backup has had its chance to go off (BackupAlarms.GRACE_MS in the app).
     */
    private const BACKUP_KEEP_MINUTES = 10;

    /** The most a sync message's list may take: a Firebase message holds 4 KB in all. */
    private const SYNC_BYTES = 3000;

    /** A job someone is on stays on the crew's phones this long past its time if nobody starts it. */
    private const LIVE_GRACE_MINUTES = 90;

    /** New booking requests are announced to the administrators' phones only this long after they came in. */
    private const NEW_REQUEST_MINUTES = 30;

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
                throw new BookingActionException(__('This job no longer needs an answer.'));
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
            DB::afterCommit(fn () => $this->updateLive($booking));
        });
    }

    /**
     * The job on its crew's phones as a Live Update: counting down to the start once someone is on
     * it, then the time on site once a technician starts it, and gone when it is done, moved or
     * cancelled. Sent after an answer, and when the job's status or time changes (Booking::booted).
     * The phones shown it are remembered, so they are told when it ends, even if they left the crew.
     */
    public function updateLive(Booking $booking): void
    {
        if (! $this->staffApp->isConfigured()) {
            return;
        }

        $booking = $booking->fresh(['area', 'customer', 'services', 'technicians', 'report', 'reminders']);

        if ($booking === null) {
            return;
        }

        $key = 'live-job:'.$booking->booking_id;
        $live = $this->liveMessage($booking);
        $crew = $live === null ? [] : $booking->technicians
            ->filter(fn (User $tech): bool => $tech->isActive() && $tech->app_push_token_hash !== null)
            ->pluck('user_id')
            ->all();
        $shown = Cache::get($key, []);
        $end = ['type' => 'live', 'tag' => 'job-'.$booking->booking_id, 'state' => 'end'];

        foreach (User::query()->whereKey(array_unique([...$shown, ...$crew]))->whereNotNull('app_push_token_hash')->get() as $user) {
            // Each phone in its owner's language (worded again only for the crew, a few people).
            $message = in_array($user->user_id, $crew, true)
                ? $this->withLocale($this->languageOf($user), fn (): ?array => $this->liveMessage($booking)) ?? $end
                : $end;

            if ($this->staffApp->send((string) $user->appPushToken(), $message) === 'expired') {
                $user->forgetAppPushToken();
            }
        }

        $crew === [] ? Cache::forget($key) : Cache::put($key, $crew, now()->addHours(12));
    }

    /**
     * The coming job alarms for this person, for the staff app to keep as backup alarms: the first
     * ring of each job time that nobody has answered yet, from just before now until BACKUP_HOURS ahead.
     *
     * @return list<array{tag: string, at: int, title: string, body: string}> at: when the alarm is due, in milliseconds since 1970
     */
    public function scheduleFor(User $user, ?CarbonImmutable $now = null): array
    {
        $upcoming = $this->upcoming($now ?? CarbonImmutable::now());

        return $this->withLocale($this->languageOf($user), fn (): array => $this->scheduleFrom($upcoming, $user));
    }

    /**
     * Sends each staff app whose coming alarms changed (a job assigned, moved, answered or
     * cancelled, or an alarm passed) the new list. A phone is sent its list again after a day, or
     * when the app's push address changes. Runs with the alarms, every minute.
     */
    public function syncPhones(?CarbonImmutable $now = null): int
    {
        if (! $this->staffApp->isConfigured()) {
            return 0;
        }

        $phones = User::active()->whereNotNull('app_push_token_hash')->get();

        if ($phones->isEmpty()) {
            return 0;
        }

        $upcoming = $this->upcoming($now ?? CarbonImmutable::now());
        $sent = 0;

        foreach ($phones as $user) {
            $schedule = $this->withLocale($this->languageOf($user), fn (): array => $this->scheduleFrom($upcoming, $user));
            $alarms = json_encode($schedule, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            // Long job names: the soonest alarms that fit in one message.
            while (strlen($alarms) > self::SYNC_BYTES && $schedule !== []) {
                array_pop($schedule);
                $alarms = json_encode($schedule, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }

            $version = hash('sha256', $user->app_push_token_hash.'|'.$alarms);
            $key = 'alarm-schedule:'.$user->user_id;

            if (Cache::get($key) === $version) {
                continue;
            }

            $outcome = $this->staffApp->send((string) $user->appPushToken(), ['type' => 'sync', 'tag' => 'sync', 'alarms' => $alarms]);

            if ($outcome === 'sent') {
                Cache::put($key, $version, now()->addDay());
                $sent++;
            } elseif ($outcome === 'expired') {
                $user->forgetAppPushToken();
            }
        }

        return $sent;
    }

    /**
     * A customer's new booking request (from the website) reaches the administrators' phones as a
     * plain notification, so a request sent at night is seen without opening Cooltek. Runs with the
     * alarms, every minute: one notification for whatever came in since, replacing the last one.
     * Requests older than NEW_REQUEST_MINUTES are never announced (no burst after a long sleep), and
     * neither are ones already answered. Returns the number of requests announced.
     */
    public function tellAdminsAboutNewRequests(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        $requests = Booking::query()
            ->with(['services', 'area:area_id,area_name'])
            ->status(BookingStatus::Pending)
            ->where('source', BookingSource::Link)
            ->whereNull('admins_notified_at')
            ->where('created_at', '>=', $now->subMinutes(self::NEW_REQUEST_MINUTES))
            ->orderBy('booking_id')
            ->get();

        if ($requests->isEmpty()) {
            return 0;
        }

        // Marked before sending: a slow or failing phone never makes a request announced twice.
        Booking::query()->whereKey($requests->modelKeys())->update(['admins_notified_at' => $now]);

        foreach (User::active()->where('role', UserRole::Admin)->get() as $admin) {
            $this->deliver($admin, $this->withLocale($this->languageOf($admin), fn (): array => $this->newRequestsMessage($requests)));
        }

        return $requests->count();
    }

    /**
     * The alarm page for a job the phone rang for by itself (a backup alarm). It is this job
     * time's alarm: this person's own if one rang for them, else anyone's. When none was recorded
     * (the server's alarm never went out), the ring is recorded now, for this person. Null when the
     * job no longer rings.
     */
    public function reminderFor(Booking $booking, User $user): ?Reminder
    {
        $start = $booking->startsAt();

        if ($start === null || ! in_array($booking->status, self::RINGING, true)) {
            return null;
        }

        $thisTime = $this->remindersFor($booking->loadMissing('reminders'), $start)->sortByDesc('remind_at');

        return $thisTime->firstWhere('user_id', $user->user_id)
            ?? $thisTime->first()
            ?? Reminder::create([
                'booking_id' => $booking->booking_id,
                'user_id' => $user->user_id,
                'job_starts_at' => $start,
                'remind_at' => CarbonImmutable::now(),
                'status' => ReminderStatus::Sent,
            ]);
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

        return ['label' => __('Alarm rang · no answer yet'), 'tone' => 'ringing'];
    }

    /** A test alarm for this person's phones ('sent', 'expired', 'failed' or 'none' without a phone). */
    public function test(User $user): string
    {
        return $this->deliver($user, $this->withLocale($this->languageOf($user), fn (): array => [
            'title' => __('Cooltek alarms work on this phone'),
            'body' => __('This is how a job alarm looks. Real ones ring :count minutes before each job.', ['count' => config('cooltek.alarms.lead_minutes')]),
            'url' => route('alarms.edit'),
            'tag' => 'test',
            'alarm' => true,
        ]));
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

        if ($this->deliver($user, $this->withLocale($this->languageOf($user), fn (): array => $this->message($booking, $reminder))) === 'sent') {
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
     * What the phone shows (wording), and where its buttons lead.
     *
     * @return array{title: string, body: string, url: string, tag: string, alarm: true, actions: list<array{action: string, title: string}>, onItUrl: string}
     */
    private function message(Booking $booking, Reminder $reminder): array
    {
        return $this->wording($booking) + [
            'url' => route('alarms.show', $reminder),
            // One notification per job: each repeat replaces the last instead of piling up.
            'tag' => 'job-'.$booking->booking_id,
            // Rings as an alarm: long vibration, and a loud siren on any Cooltek page open on screen.
            'alarm' => true,
            'actions' => [
                ['action' => 'on-it', 'title' => __('On it')],
                ['action' => 'open', 'title' => __('Delay or send someone')],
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
            throw new BookingActionException(__('Pick a time later than :time.', ['time' => $booking->timeLabel()]));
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

    /**
     * "New booking request": the services, town and day for one; how many for several. No customer
     * name, since it shows on a locked phone.
     *
     * @param  Collection<int, Booking>  $requests
     * @return array{title: string, body: string, url: string, tag: string}
     */
    private function newRequestsMessage(Collection $requests): array
    {
        $booking = $requests->first();

        return [
            'title' => $requests->count() === 1 ? __('New booking request') : __(':count new booking requests', ['count' => $requests->count()]),
            'body' => $requests->count() === 1
                ? __(':services in :town, for :day.', [
                    'services' => $booking->services->pluck('type_name')->join(' + '),
                    'town' => $booking->area->area_name,
                    'day' => $booking->preferred_date->translatedFormat('D, M j'),
                ])
                : __('Open Requests to answer them.'),
            'url' => route('admin.requests.index'),
            'tag' => 'new-requests',
        ];
    }

    /** Technicians just sent to a job hear about it on their phone. */
    private function tellNewCrew(Booking $booking, array $userIds): void
    {
        foreach (User::query()->whereKey($userIds)->get() as $user) {
            $this->deliver($user, $this->withLocale($this->languageOf($user), fn (): array => [
                'title' => __('You were sent to a job at :time', ['time' => $booking->timeLabel()]),
                'body' => __(':services in :town. Open it for the address.', ['services' => $booking->services->pluck('type_name')->join(' + '), 'town' => $booking->area->area_name]),
                'url' => route('tech.jobs.show', $booking),
                'tag' => 'sent-'.$booking->booking_id,
            ]));
        }
    }

    /**
     * Jobs whose first alarm is still to come (within BACKUP_HOURS) or rang in the last few minutes,
     * and that nobody has answered for, soonest first, with when that alarm is due. One query for every phone.
     *
     * @return Collection<int, array{booking: Booking, ringsAt: CarbonImmutable}>
     */
    private function upcoming(CarbonImmutable $now): Collection
    {
        $lead = (int) config('cooltek.alarms.lead_minutes');
        $until = $now->addHours(self::BACKUP_HOURS);

        return Booking::query()
            ->status(...self::RINGING)
            ->whereNotNull('scheduled_time')
            ->whereBetween('scheduled_date', [$now->toDateString(), $until->addDay()->toDateString()])
            ->with(['area:area_id,area_name', 'customer:customer_id,full_name', 'services', 'technicians', 'reminders'])
            ->get()
            ->map(fn (Booking $booking): array => ['booking' => $booking, 'ringsAt' => $booking->startsAt()?->subMinutes($lead)])
            ->filter(fn (array $job): bool => $job['ringsAt'] !== null
                && $job['ringsAt']->gt($now->subMinutes(self::BACKUP_KEEP_MINUTES))
                && $job['ringsAt']->lte($until)
                && ! $this->remindersFor($job['booking'], $job['booking']->startsAt())->contains(
                    fn (Reminder $reminder): bool => $reminder->status === ReminderStatus::Acknowledged,
                ))
            ->sortBy(fn (array $job): int => $job['ringsAt']->getTimestamp())
            ->values();
    }

    /**
     * This person's share of the coming alarms: every job for an administrator, the crew's own
     * jobs for a technician. Worded like the alarm itself (customer's name masked).
     *
     * @param  Collection<int, array{booking: Booking, ringsAt: CarbonImmutable}>  $upcoming
     * @return list<array{tag: string, at: int, title: string, body: string}>
     */
    private function scheduleFrom(Collection $upcoming, User $user): array
    {
        if (! $user->isActive()) {
            return [];
        }

        return $upcoming
            ->filter(fn (array $job): bool => $user->isAdmin() || $job['booking']->technicians->contains('user_id', $user->user_id))
            ->take(self::BACKUP_COUNT)
            ->map(fn (array $job): array => ['tag' => 'job-'.$job['booking']->booking_id, 'at' => $job['ringsAt']->getTimestampMs()] + $this->wording($job['booking']))
            ->values()
            ->all();
    }

    /**
     * What the crew's phones show for a job they are on, or null when it is not on: started (time
     * on site), or someone answered "On it" for this job time and it has not long passed.
     *
     * @return array{type: 'live', tag: string, state: 'coming'|'working', title: string, body: string, at: int, url: string}|null
     */
    private function liveMessage(Booking $booking): ?array
    {
        $start = $booking->startsAt();
        $working = $booking->status === BookingStatus::InProgress;
        $onIt = $start !== null
            && in_array($booking->status, self::RINGING, true)
            && CarbonImmutable::now()->lt($start->addMinutes(self::LIVE_GRACE_MINUTES))
            && $this->remindersFor($booking, $start)->contains(fn (Reminder $reminder): bool => $reminder->response === AlarmResponse::OnIt);

        if (! $working && ! $onIt) {
            return null;
        }

        $wording = $this->wording($booking);

        return [
            'type' => 'live',
            'tag' => 'job-'.$booking->booking_id,
            'state' => $working ? 'working' : 'coming',
            'title' => $working ? __('On site · :town', ['town' => $booking->area->area_name]) : $wording['title'],
            'body' => __(':services for :name.', ['services' => $booking->services->pluck('type_name')->join(' + '), 'name' => NameMask::mask($booking->customer->full_name)]),
            // Coming: when the job starts (the countdown). Working: when it started (time on site).
            'at' => ($working ? CarbonImmutable::parse($booking->report?->started_at ?? now()) : $start)->getTimestampMs(),
            'url' => route('tech.jobs.show', $booking),
        ];
    }

    /**
     * What a job alarm says. A lock screen can be seen by others, so the customer's name is
     * masked and no address is shown; the alarm page (after unlocking) has the details.
     *
     * @return array{title: string, body: string}
     */
    private function wording(Booking $booking): array
    {
        return [
            'title' => __('Job at :time · :town', ['time' => $booking->timeLabel(), 'town' => $booking->area->area_name]),
            'body' => __(':services for :name. Is someone on it?', ['services' => $booking->services->pluck('type_name')->join(' + '), 'name' => NameMask::mask($booking->customer->full_name)]),
        ];
    }

    /** The language this person picked (alarms are sent with no page open), else the site's default. */
    private function languageOf(User $user): string
    {
        return array_key_exists((string) $user->locale, config('cooltek.locales')) ? $user->locale : config('app.locale');
    }

    /** @return Collection<int, Reminder> */
    private function remindersFor(Booking $booking, CarbonImmutable $start): Collection
    {
        return $booking->reminders->filter(
            fn (Reminder $reminder): bool => $reminder->job_starts_at?->format('Y-m-d H:i') === $start->format('Y-m-d H:i'),
        );
    }
}
