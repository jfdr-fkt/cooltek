<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\ReminderStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Reminder;
use App\Models\User;
use App\Services\AlarmService;
use App\Services\AppPushSender;
use App\Services\FcmSender;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Backup job alarms and the alarm setup of each phone: the staff app reports what the phone allows
 * and gets back the coming alarms to keep, phones are sent their list when it changes, a backup
 * alarm opens the job's alarm, and the Staff page shows whose alarms will ring. The app is faked.
 */
class BackupAlarmsTest extends TestCase
{
    use RefreshDatabase;

    private const APP = 'Mozilla/5.0 (Linux; Android 15) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36 CooltekStaffApp/1.0';

    /** What a phone that allows everything reports. */
    private const ALL_ALLOWED = ['notifications' => true, 'fullScreen' => true, 'background' => true, 'autostart' => true, 'version' => '1.0', 'backups' => 0];

    /** @var AppPushSender&object{sent: list<array{token: string, message: array}>} */
    private AppPushSender $apps;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();

        $this->apps = new class implements AppPushSender
        {
            public array $sent = [];

            public function isConfigured(): bool
            {
                return true;
            }

            public function send(string $token, array $message): string
            {
                $this->sent[] = ['token' => $token, 'message' => $message];

                return 'sent';
            }
        };
        $this->app->instance(AppPushSender::class, $this->apps);
        $this->travelTo(CarbonImmutable::today()->setTime(6, 0));
    }

    public function test_checking_in_saves_what_the_phone_allows_and_returns_only_your_coming_alarms(): void
    {
        $tech = User::factory()->create()->fresh();
        $other = User::factory()->create()->fresh();
        $admin = User::factory()->admin()->create()->fresh();
        $mine = $this->jobAt('09:00', $tech, 'Juan Dela Cruz');
        $theirs = $this->jobAt('10:00', $other);

        $alarms = $this->actingAs($tech)->withHeader('User-Agent', self::APP)
            ->postJson(route('alarms.check-in'), ['autostart' => false] + self::ALL_ALLOWED)
            ->assertOk()
            ->json('alarms');

        $this->assertCount(1, $alarms);
        $this->assertSame('job-'.$mine->booking_id, $alarms[0]['tag']);
        $this->assertSame(CarbonImmutable::today()->setTime(8, 30)->getTimestampMs(), $alarms[0]['at'], 'The first ring: 30 minutes before.');
        $this->assertStringNotContainsString('Juan', $alarms[0]['body'], 'Lock-screen text: the name is masked.');

        $tech->refresh();
        $this->assertFalse($tech->app_status['autostart']);
        $this->assertTrue($tech->app_status['background']);
        $this->assertNotNull($tech->app_checked_at);

        $this->actingAs($admin)->postJson(route('alarms.check-in'), self::ALL_ALLOWED)
            ->assertOk()
            ->assertJsonPath('alarms.*.tag', ['job-'.$mine->booking_id, 'job-'.$theirs->booking_id]);
    }

    public function test_answered_started_and_long_past_jobs_are_not_kept(): void
    {
        $tech = User::factory()->create()->fresh();
        $keep = $this->jobAt('09:00', $tech);
        $this->jobAt('09:30', $tech, status: BookingStatus::InProgress);
        $answered = $this->jobAt('10:00', $tech);
        Reminder::create(['booking_id' => $answered->booking_id, 'user_id' => $tech->user_id, 'job_starts_at' => $answered->startsAt(), 'remind_at' => now(), 'status' => ReminderStatus::Acknowledged]);
        $this->jobAt('06:20', $tech);
        $justRang = $this->jobAt('06:25', $tech);

        $this->actingAs($tech)->postJson(route('alarms.check-in'), self::ALL_ALLOWED)
            ->assertOk()
            ->assertJsonPath('alarms.*.tag', ['job-'.$justRang->booking_id, 'job-'.$keep->booking_id]);
    }

    public function test_a_check_in_needs_a_logged_in_person_and_a_plain_report(): void
    {
        $user = User::factory()->create()->fresh();

        $this->postJson(route('alarms.check-in'), self::ALL_ALLOWED)->assertUnauthorized();
        $this->actingAs($user)->postJson(route('alarms.check-in'), ['version' => '<b>1</b>'] + self::ALL_ALLOWED)->assertJsonValidationErrors('version');
        $this->actingAs($user)->postJson(route('alarms.check-in'), ['backups' => 999] + self::ALL_ALLOWED)->assertJsonValidationErrors('backups');
        $this->actingAs($user)->postJson(route('alarms.check-in'), array_diff_key(self::ALL_ALLOWED, ['autostart' => true]))->assertJsonValidationErrors('autostart');

        $this->assertNull($user->fresh()->app_status);
    }

    public function test_each_phone_is_sent_its_list_when_it_changes(): void
    {
        $tech = User::factory()->create()->fresh();
        $tech->useAppPushToken(str_pad('tech-Fid_', 22, 'x'));
        $this->jobAt('09:00', $tech);
        $alarms = app(AlarmService::class);

        $this->assertSame(1, $alarms->syncPhones());
        $this->assertSame(0, $alarms->syncPhones(), 'Nothing changed: nothing sent.');

        $this->jobAt('11:00', $tech);
        $this->assertSame(1, $alarms->syncPhones());

        $message = end($this->apps->sent)['message'];
        $this->assertSame('sync', $message['type']);
        $this->assertCount(2, json_decode($message['alarms'], true));
        $this->assertSame(['type' => 'sync', 'tag' => 'sync', 'alarms' => $message['alarms']], FcmSender::data($message));
    }

    public function test_a_backup_alarm_opens_that_jobs_alarm_for_the_crew_only(): void
    {
        $tech = User::factory()->create()->fresh();
        $stranger = User::factory()->create()->fresh();
        $job = $this->jobAt('09:00', $tech);
        $this->travelTo(CarbonImmutable::today()->setTime(8, 32));

        // The server's alarm never went out: the ring is recorded now, for the person who heard it.
        $this->actingAs($tech)->get(route('alarms.job', $job))->assertRedirect(route('alarms.show', $reminder = Reminder::sole()));
        $this->assertSame($tech->user_id, $reminder->user_id);
        $this->assertSame(ReminderStatus::Sent, $reminder->status);

        $this->actingAs($tech)->get(route('alarms.job', $job))->assertRedirect(route('alarms.show', $reminder));
        $this->assertSame(1, Reminder::count(), 'Opened again: the same alarm.');

        $this->actingAs($stranger)->get(route('alarms.job', $job))->assertForbidden();

        $job->forceFill(['status' => BookingStatus::Cancelled])->save();
        $this->actingAs($tech)->get(route('alarms.job', $job))->assertRedirect(route('tech.jobs.show', $job));
    }

    public function test_the_staff_page_shows_whose_job_alarms_will_ring(): void
    {
        $admin = User::factory()->admin()->create()->fresh();
        $ready = User::factory()->create(['full_name' => 'Ready Person'])->fresh();
        $ready->useAppPushToken(str_pad('ready-Fid_', 22, 'x'));
        $ready->forceFill(['app_status' => self::ALL_ALLOWED, 'app_checked_at' => now()])->save();
        $tecno = User::factory()->create(['full_name' => 'Tecno Person'])->fresh();
        $tecno->useAppPushToken(str_pad('tecno-Fid_', 22, 'x'));
        $tecno->forceFill(['app_status' => ['autostart' => false, 'background' => false] + self::ALL_ALLOWED, 'app_checked_at' => now()])->save();

        $this->actingAs($admin)->get(route('admin.staff.index'))
            ->assertOk()
            ->assertSee('Job alarms ready on the Cooltek Staff app')
            ->assertSee('Job alarms need setting up on their phone: Screen off, Auto-start')
            ->assertSee('Job alarms not set up');
    }

    private function jobAt(string $time, User $tech, string $customer = 'Maria Santos', BookingStatus $status = BookingStatus::Scheduled): Booking
    {
        return Booking::factory()
            ->scheduledOn(CarbonImmutable::today(), $time, $status)
            ->assignedTo($tech)
            ->create(['customer_id' => Customer::factory()->create(['full_name' => $customer])->customer_id]);
    }
}
