<?php

namespace Tests\Feature;

use App\Enums\AlarmResponse;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Reminder;
use App\Models\User;
use App\Services\AlarmService;
use App\Services\AppPushSender;
use App\Services\BookingService;
use App\Services\FcmSender;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

/**
 * The Cooltek Staff Android app: it hands its Firebase token to the server, job alarms ring it, an
 * answer anywhere stops it ringing, and the Firebase sender signs in and sends correctly. Nothing
 * leaves the test: the app is faked, and Google's addresses are faked with Http::fake().
 */
class StaffAppTest extends TestCase
{
    use RefreshDatabase;

    private const APP = 'Mozilla/5.0 (Linux; Android 15) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36 CooltekStaffApp/1.0';

    /** @var AppPushSender&object{sent: list<array{token: string, message: array}>, outcome: string} */
    private AppPushSender $apps;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();

        $this->apps = new class implements AppPushSender
        {
            public array $sent = [];

            public string $outcome = 'sent';

            public function isConfigured(): bool
            {
                return true;
            }

            public function send(string $token, array $message): string
            {
                $this->sent[] = ['token' => $token, 'message' => $message];

                return $this->outcome;
            }
        };
        $this->app->instance(AppPushSender::class, $this->apps);
    }

    public function test_one_phone_rings_for_whoever_logged_in_on_it_last(): void
    {
        $token = $this->token('phone1');
        $first = User::factory()->create()->fresh();
        $second = User::factory()->create()->fresh();

        $this->actingAs($first)->postJson(route('alarms.app'), ['token' => $token])->assertOk();

        $this->assertSame($token, $first->fresh()->appPushToken());
        $this->assertNotSame($token, DB::table('users')->where('user_id', $first->user_id)->value('app_push_token'), 'Stored encrypted.');

        $this->actingAs($second)->postJson(route('alarms.app'), ['token' => $token])->assertOk();

        $this->assertNull($first->fresh()->appPushToken());
        $this->assertSame($token, $second->fresh()->appPushToken());
    }

    public function test_only_a_token_shaped_value_from_a_logged_in_person_is_saved(): void
    {
        $user = User::factory()->create()->fresh();

        $this->postJson(route('alarms.app'), ['token' => $this->token('guest')])->assertUnauthorized();
        $this->actingAs($user)->postJson(route('alarms.app'), ['token' => 'short'])->assertJsonValidationErrors('token');
        $this->actingAs($user)->postJson(route('alarms.app'), ['token' => str_repeat('a', 30).'<script>'])->assertJsonValidationErrors('token');

        $this->assertNull($user->fresh()->appPushToken());
    }

    public function test_job_alarms_ring_the_app_and_an_answer_stops_every_phone(): void
    {
        $this->travelTo(CarbonImmutable::today()->setTime(8, 30));
        $admin = User::factory()->admin()->create()->fresh();
        $tech = User::factory()->create()->fresh();
        $tech->useAppPushToken($this->token('tech'));
        $job = Booking::factory()
            ->scheduledOn(CarbonImmutable::today(), '09:00', BookingStatus::Scheduled)
            ->assignedTo($tech)
            ->create(['customer_id' => Customer::factory()->create(['full_name' => 'Juan Dela Cruz'])->customer_id]);

        $this->assertSame(2, app(AlarmService::class)->ringDue());

        $this->assertCount(1, $this->apps->sent, 'Only the person with the app set up.');
        $alarm = $this->apps->sent[0];
        $this->assertSame($this->token('tech'), $alarm['token']);
        $this->assertTrue($alarm['message']['alarm']);
        $this->assertSame('job-'.$job->booking_id, $alarm['message']['tag']);
        $this->assertStringNotContainsString('Juan', $alarm['message']['body']);
        $this->assertStringContainsString('/on-it', $alarm['message']['onItUrl']);

        // The admin answers on a computer: the tech's phone is told to stop ringing.
        $this->actingAs($admin)
            ->post(route('alarms.answer', Reminder::where('user_id', $admin->user_id)->first()), ['response' => 'on_it'])
            ->assertSessionHasNoErrors();

        $stop = collect($this->apps->sent)->firstWhere('message.type', 'stop');
        $this->assertSame(['type' => 'stop', 'tag' => 'job-'.$job->booking_id], $stop['message']);
        $this->assertSame($this->token('tech'), $stop['token']);
    }

    public function test_once_someone_is_on_a_job_the_crews_phones_follow_it_until_it_is_done(): void
    {
        $this->travelTo(CarbonImmutable::today()->setTime(8, 30));
        $admin = User::factory()->admin()->create()->fresh();
        $tech = User::factory()->create()->fresh();
        $tech->useAppPushToken($this->token('tech'));
        $job = Booking::factory()
            ->scheduledOn(CarbonImmutable::today(), '09:00', BookingStatus::Scheduled)
            ->assignedTo($tech)
            ->create(['customer_id' => Customer::factory()->create(['full_name' => 'Juan Dela Cruz'])->customer_id]);
        $alarms = app(AlarmService::class);
        $alarms->ringDue();

        $alarms->answer($job, $admin, AlarmResponse::OnIt);

        $coming = $this->liveMessages()->sole();
        $this->assertSame($this->token('tech'), $coming['token']);
        $this->assertSame('coming', $coming['message']['state']);
        $this->assertSame(CarbonImmutable::today()->setTime(9, 0)->getTimestampMs(), $coming['message']['at'], 'Counts down to the start.');
        $this->assertStringNotContainsString('Juan', $coming['message']['body']);

        $this->travelTo(CarbonImmutable::today()->setTime(9, 5));
        app(BookingService::class)->start($job, $tech);
        $working = $this->liveMessages()->last()['message'];
        $this->assertSame('working', $working['state']);
        $this->assertSame(CarbonImmutable::today()->setTime(9, 5)->getTimestampMs(), $working['at'], 'Time on site, from the start.');

        $job->fresh()->forceFill(['status' => BookingStatus::Completed])->save();
        $this->assertSame(['type' => 'live', 'tag' => 'job-'.$job->booking_id, 'state' => 'end'], $this->liveMessages()->last()['message']);

        // A job nobody is on can change without the phones being told anything.
        $sent = $this->liveMessages()->count();
        $other = Booking::factory()->scheduledOn(CarbonImmutable::today(), '14:00', BookingStatus::Scheduled)->assignedTo($tech)->create();
        $other->forceFill(['scheduled_time' => '15:00'])->save();
        $this->assertCount($sent, $this->liveMessages());
    }

    public function test_an_app_that_was_removed_is_forgotten(): void
    {
        $user = User::factory()->create()->fresh();
        $user->useAppPushToken($this->token('gone'));
        $this->apps->outcome = 'expired';

        $this->actingAs($user)->post(route('alarms.test'))->assertSessionHas('error');

        $this->assertNull($user->fresh()->appPushToken());
    }

    public function test_logging_out_in_the_app_lets_that_phone_go_but_a_browser_logout_does_not(): void
    {
        $user = User::factory()->create()->fresh();
        $user->useAppPushToken($this->token('mine'));

        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));
        $this->assertNotNull($user->fresh()->appPushToken(), 'Logging out on a computer keeps the phone ringing.');

        $this->actingAs($user)->withHeader('User-Agent', self::APP)->post(route('logout'));
        $this->assertNull($user->fresh()->appPushToken());
    }

    public function test_inside_the_app_the_alarm_page_shows_the_apps_settings(): void
    {
        $user = User::factory()->create()->fresh();

        $this->actingAs($user)->withHeader('User-Agent', self::APP)->get(route('alarms.edit'))
            ->assertOk()
            ->assertSee('data-app-alarms', false)
            ->assertSee('data-app-register="'.route('alarms.app').'"', false)
            ->assertDontSee('data-push ', false);

        $this->actingAs($user)->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 15) Chrome/131.0 Mobile')->get(route('alarms.edit'))
            ->assertOk()
            ->assertDontSee('data-app-alarms', false)
            ->assertDontSee('data-app-register', false);
    }

    public function test_firebase_sign_in_is_signed_with_the_service_account_and_reused(): void
    {
        [$key, $privatePem] = $this->rsaKey();
        config(['cooltek.push.app_credentials' => base64_encode(json_encode([
            'type' => 'service_account',
            'project_id' => 'cooltek-staff',
            'client_email' => 'push@cooltek-staff.iam.gserviceaccount.com',
            'private_key' => $privatePem,
        ]))]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::sequence()
                ->push(['name' => 'projects/cooltek-staff/messages/1'])
                ->push(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404),
        ]);
        $sender = new FcmSender;

        $this->assertTrue($sender->isConfigured());
        $this->assertSame('sent', $sender->send($this->token('a'), ['title' => 'Job at 9:00 AM', 'body' => 'Cleaning', 'url' => 'https://cooltek.test/alarms/1', 'tag' => 'job-1', 'alarm' => true, 'onItUrl' => 'https://cooltek.test/alarms/1/on-it?signature=x']));
        $this->assertSame('expired', $sender->send($this->token('b'), ['type' => 'stop', 'tag' => 'job-1']));

        Http::assertSentCount(3, 'One sign-in for both messages.');
        Http::assertSent(function (Request $request) use ($key): bool {
            if ($request->url() !== 'https://oauth2.googleapis.com/token') {
                return false;
            }
            [$header, $claims, $signature] = explode('.', $request['assertion']);
            $decode = fn (string $part): string => base64_decode(strtr($part, '-_', '+/'));
            $this->assertSame(1, openssl_verify($header.'.'.$claims, $decode($signature), openssl_pkey_get_details($key)['key'], OPENSSL_ALGO_SHA256));
            $this->assertSame('push@cooltek-staff.iam.gserviceaccount.com', json_decode($decode($claims), true)['iss']);

            return true;
        });
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://fcm.googleapis.com/v1/projects/cooltek-staff/messages:send'
            && $request->hasHeader('Authorization', 'Bearer ya29.test')
            && $request['message']['android']['priority'] === 'HIGH'
            && $request['message']['data'] === ['type' => 'alarm', 'tag' => 'job-1', 'title' => 'Job at 9:00 AM', 'body' => 'Cleaning', 'url' => 'https://cooltek.test/alarms/1', 'on_it_url' => 'https://cooltek.test/alarms/1/on-it?signature=x']);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://fcm.googleapis.com/')
            && $request['message']['data'] === ['type' => 'stop', 'tag' => 'job-1']
            && $request['message']['android']['priority'] === 'NORMAL');
    }

    public function test_firebase_is_off_without_a_service_account_key(): void
    {
        foreach (['', 'not base64 at all', base64_encode('{"type":"authorized_user"}')] as $setting) {
            config(['cooltek.push.app_credentials' => $setting]);
            $this->assertFalse((new FcmSender)->isConfigured());
        }
    }

    /** @return Collection<int, array{token: string, message: array}> */
    private function liveMessages(): Collection
    {
        return collect($this->apps->sent)->where('message.type', 'live')->values();
    }

    /** Something shaped like a Firebase installation ID (22 letters, digits, - and _). */
    private function token(string $name): string
    {
        return str_pad($name.'-Fid_', 22, 'x');
    }

    /**
     * A throwaway RSA key and its PEM, made for this test only.
     *
     * @return array{0: OpenSSLAsymmetricKey, 1: string}
     */
    private function rsaKey(): array
    {
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];

        // Windows builds of PHP keep openssl.cnf next to php.exe, where OpenSSL does not look by itself.
        foreach ([[], ['config' => dirname(PHP_BINARY).'/extras/ssl/openssl.cnf']] as $config) {
            $key = openssl_pkey_new($options + $config);

            if ($key && openssl_pkey_export($key, $pem, null, $config)) {
                return [$key, $pem];
            }
        }

        $this->markTestSkipped('This PHP cannot make RSA keys (openssl.cnf not found).');
    }
}
