<?php

namespace Tests\Feature;

use App\Enums\AlarmResponse;
use App\Enums\BookingStatus;
use App\Enums\ReminderStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Reminder;
use App\Models\User;
use App\Services\AlarmService;
use App\Services\PushSender;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Job alarms (F4, S8): ring before each job for the admins and the crew, repeat until someone answers,
 * and the answers (On it, Delay, Send a technician). Phones are faked: nothing leaves the test.
 */
class JobAlarmTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $tech;

    private Booking $job;

    /** @var PushSender&object{sent: list<array{endpoint: string, message: array}>, outcome: string} */
    private PushSender $phones;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();

        $this->phones = new class implements PushSender
        {
            public array $sent = [];

            public string $outcome = 'sent';

            public function isConfigured(): bool
            {
                return true;
            }

            public function send(array $subscription, array $message): string
            {
                $this->sent[] = ['endpoint' => $subscription['endpoint'], 'message' => $message];

                return $this->outcome;
            }
        };
        $this->app->instance(PushSender::class, $this->phones);

        $this->travelTo(CarbonImmutable::today()->setTime(8, 0));
        $this->admin = $this->withPhone(User::factory()->admin()->create(['full_name' => 'Maria Santos']), 'admin');
        $this->tech = $this->withPhone(User::factory()->create(['full_name' => 'Jose Reyes']), 'jose');
        $customer = Customer::factory()->create(['full_name' => 'Juan Dela Cruz']);
        $this->job = Booking::factory()
            ->scheduledOn(CarbonImmutable::today(), '09:00', BookingStatus::Scheduled)
            ->assignedTo($this->tech)
            ->create(['customer_id' => $customer->customer_id]);
    }

    public function test_it_rings_the_admins_and_the_crew_before_the_job_and_repeats_until_answered(): void
    {
        $bystander = $this->withPhone(User::factory()->create(), 'other');

        $this->assertSame(0, $this->ringAt(8, 29), 'Nothing before 30 minutes ahead.');
        $this->assertSame(2, $this->ringAt(8, 30));
        $this->assertEqualsCanonicalizing(['https://fcm.googleapis.com/fcm/send/admin', 'https://fcm.googleapis.com/fcm/send/jose'], array_column($this->phones->sent, 'endpoint'));
        $this->assertNotContains($bystander->pushSubscription()['endpoint'], array_column($this->phones->sent, 'endpoint'));
        $this->assertSame(2, Reminder::where('status', ReminderStatus::Sent)->count());

        // A lock screen can be seen by anyone: masked name, no address.
        $message = $this->phones->sent[0]['message'];
        $this->assertStringStartsWith('Job at 9:00 AM', $message['title']);
        $this->assertStringNotContainsString('Juan', $message['title'].$message['body']);
        $this->assertStringContainsString('J••• D••• C•••', $message['body']);

        $this->assertSame(0, $this->ringAt(8, 39), 'Not again before 10 minutes.');
        $this->assertSame(2, $this->ringAt(8, 40));

        $this->actingAs($this->tech)
            ->post(route('alarms.answer', Reminder::where('user_id', $this->tech->user_id)->first()), ['response' => 'on_it'])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $this->ringAt(8, 50), 'An answer stops the repeats for everyone.');
        $this->assertSame(0, Reminder::where('status', '!=', ReminderStatus::Acknowledged)->count());
        $this->assertEquals([AlarmResponse::OnIt], Reminder::whereNotNull('response')->get()->pluck('response')->unique()->values()->all());
        $this->assertSame([$this->tech->user_id], Reminder::whereNotNull('response')->distinct()->pluck('user_id')->all(), 'Only the person who answered is credited.');

        $this->actingAs($this->admin)->get(route('admin.today'))->assertOk()->assertSee('On it · Jose')->assertDontSee('No answer yet');
    }

    public function test_each_phone_gets_the_alarm_in_its_owners_language(): void
    {
        $this->tech->forceFill(['locale' => 'ceb'])->save();

        $this->ringAt(8, 30);

        $byPhone = collect($this->phones->sent)->pluck('message', 'endpoint');
        $this->assertStringStartsWith('Job at 9:00 AM', $byPhone['https://fcm.googleapis.com/fcm/send/admin']['title']);
        $this->assertStringStartsWith('Trabaho sa 9:00 AM', $byPhone['https://fcm.googleapis.com/fcm/send/jose']['title']);
        $this->assertStringEndsWith('Naa na bay moadto?', $byPhone['https://fcm.googleapis.com/fcm/send/jose']['body']);
        $this->assertSame('en', app()->getLocale(), 'The language goes back after each phone.');
    }

    public function test_delay_moves_the_job_and_it_rings_again_before_the_new_time(): void
    {
        $this->ringAt(8, 30);
        $reminder = Reminder::where('user_id', $this->admin->user_id)->first();
        $this->actingAs($this->admin);

        $this->post(route('alarms.answer', $reminder), ['response' => 'delay', 'time' => '08:45', 'note' => 'Traffic'])
            ->assertSessionHas('error');

        $this->post(route('alarms.answer', $reminder), ['response' => 'delay', 'time' => '10:30', 'note' => 'Previous job took longer'])
            ->assertSessionHasNoErrors();

        $this->job->refresh();
        $this->assertSame(BookingStatus::Delayed, $this->job->status);
        $this->assertSame('10:30', $this->job->scheduled_time);
        $this->assertStringContainsString('Previous job took longer', $this->job->admin_note);

        $this->assertSame(0, $this->ringAt(9, 0));
        $this->assertSame(2, $this->ringAt(10, 0), 'The new time has its own alarm.');
    }

    public function test_only_an_admin_sends_a_technician_and_the_new_crew_hears_about_it(): void
    {
        $this->ringAt(8, 30);
        $helper = $this->withPhone(User::factory()->create(['full_name' => 'Mark Villanueva']), 'mark');
        $send = ['response' => 'send_tech', 'technician_ids' => [$this->tech->user_id, $helper->user_id]];

        $this->actingAs($this->tech)
            ->post(route('alarms.answer', Reminder::where('user_id', $this->tech->user_id)->first()), $send)
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->post(route('alarms.answer', Reminder::where('user_id', $this->admin->user_id)->first()), $send)
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->job->fresh()->isAssignedTo($helper));
        $told = collect($this->phones->sent)->firstWhere('endpoint', 'https://fcm.googleapis.com/fcm/send/mark');
        $this->assertStringStartsWith('You were sent to a job at 9:00 AM', $told['message']['title']);
    }

    public function test_on_it_from_the_notification_works_only_with_its_signed_link(): void
    {
        $this->ringAt(8, 30);
        $link = $this->phones->sent[0]['message']['onItUrl'];

        $this->post(str_replace('signature=', 'signature=0', $link))->assertForbidden();
        $this->assertSame(0, Reminder::where('status', ReminderStatus::Acknowledged)->count());

        $this->post($link)->assertOk();
        $this->assertSame(0, Reminder::where('status', '!=', ReminderStatus::Acknowledged)->count());

        $this->travelTo(now()->addHours(4));
        $this->post($link)->assertForbidden();
    }

    public function test_phones_are_only_saved_for_the_browsers_push_services(): void
    {
        $keys = ['p256dh' => str_repeat('B', 87), 'auth' => str_repeat('a', 22)];
        $this->actingAs($this->tech);

        foreach (['https://evil.example/push', 'http://fcm.googleapis.com/fcm/send/x', 'https://fcm.googleapis.com:8443/x', 'https://169.254.169.254/latest', 'https://fcm.googleapis.com.evil.example/x'] as $endpoint) {
            $this->postJson(route('alarms.subscribe'), ['endpoint' => $endpoint, 'keys' => $keys])->assertStatus(422);
        }

        $this->postJson(route('alarms.subscribe'), ['endpoint' => 'https://web.push.apple.com/QGuQyavXutnMH3', 'keys' => $keys])->assertOk();
        $this->assertSame('https://web.push.apple.com/QGuQyavXutnMH3', $this->tech->fresh()->pushSubscription()['endpoint']);
        $this->assertStringNotContainsString('apple', (string) DB::table('users')->where('user_id', $this->tech->user_id)->value('push_subscription'), 'Stored encrypted.');

        $this->post(route('alarms.unsubscribe'))->assertRedirect(route('alarms.edit'));
        $this->assertNull($this->tech->fresh()->pushSubscription());
    }

    public function test_a_phone_that_stopped_accepting_alarms_is_forgotten(): void
    {
        $this->phones->outcome = 'expired';

        $this->ringAt(8, 30);

        $this->assertNull($this->tech->fresh()->pushSubscription());
        $this->assertSame(2, Reminder::where('status', ReminderStatus::Pending)->count(), 'Still on the dashboard.');
        $this->actingAs($this->admin)->get(route('admin.today'))->assertSee('No answer yet: 9:00 AM job');
    }

    public function test_alarm_pages_are_for_the_people_on_the_job(): void
    {
        $this->ringAt(8, 30);
        $reminder = Reminder::where('user_id', $this->tech->user_id)->first();

        $this->get(route('alarms.show', $reminder))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('alarms.show', $reminder))->assertForbidden();
        $this->actingAs($this->tech)->get(route('alarms.show', $reminder))
            ->assertOk()->assertSee('Job at 9:00 AM')->assertSee('On it: someone is going')->assertDontSee('Send a technician');
        $this->actingAs($this->admin)->get(route('alarms.show', $reminder))->assertOk()->assertSee('Send a technician');
        $this->actingAs($this->tech)->get(route('alarms.edit'))->assertOk()->assertSee('Job alarms on this phone');
    }

    public function test_started_or_finished_jobs_do_not_ring(): void
    {
        $this->job->forceFill(['status' => BookingStatus::InProgress])->save();

        $this->assertSame(0, $this->ringAt(8, 30));
        $this->assertFalse(app(AlarmService::class)->isDue($this->job->fresh('reminders'), CarbonImmutable::today()->setTime(8, 45)));
    }

    private function ringAt(int $hour, int $minute): int
    {
        $this->travelTo(CarbonImmutable::today()->setTime($hour, $minute));

        return app(AlarmService::class)->ringDue();
    }

    private function withPhone(User $user, string $name): User
    {
        $user->forceFill(['push_subscription' => json_encode([
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$name,
            'keys' => ['p256dh' => 'BKey', 'auth' => 'auth'],
        ])])->save();

        return $user;
    }
}
