<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use App\Services\PushSender;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A customer's new booking request reaches the administrators' phones as a plain notification
 * (with the job alarms, every minute). Phones are faked: nothing leaves the test.
 */
class NewRequestNoticeTest extends TestCase
{
    use RefreshDatabase;

    /** @var PushSender&object{sent: list<array{endpoint: string, message: array}>} */
    private PushSender $phones;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();

        $this->phones = new class implements PushSender
        {
            public array $sent = [];

            public function isConfigured(): bool
            {
                return true;
            }

            public function send(array $subscription, array $message): string
            {
                $this->sent[] = ['endpoint' => $subscription['endpoint'], 'message' => $message];

                return 'sent';
            }
        };
        $this->app->instance(PushSender::class, $this->phones);

        $this->travelTo(CarbonImmutable::today()->setTime(21, 0));
        $this->withPhone(User::factory()->admin()->create(), 'admin');
        $this->withPhone(User::factory()->create(), 'tech');
    }

    public function test_a_customers_request_reaches_the_admins_phone_once_without_the_name(): void
    {
        $request = Booking::factory()->create([
            'customer_id' => Customer::factory()->create(['full_name' => 'Juan Dela Cruz', 'area_id' => $this->area('Panabo')->area_id])->customer_id,
            'area_id' => $this->area('Panabo')->area_id,
            'preferred_date' => CarbonImmutable::tomorrow(),
        ]);

        $this->artisan('cooltek:ring-alarms')->assertSuccessful();

        $this->assertCount(1, $this->phones->sent, 'The admin only: technicians do not answer requests.');
        ['endpoint' => $endpoint, 'message' => $message] = $this->phones->sent[0];
        $this->assertStringEndsWith('/admin', $endpoint);
        $this->assertSame('New booking request', $message['title']);
        $this->assertSame('Cleaning in Panabo, for '.CarbonImmutable::tomorrow()->format('D, M j').'.', $message['body']);
        $this->assertSame(route('admin.requests.index'), $message['url']);
        $this->assertArrayNotHasKey('alarm', $message, 'A plain notification: it does not ring.');
        $this->assertNotNull($request->fresh()->admins_notified_at);

        $this->travel(1)->minutes();
        $this->artisan('cooltek:ring-alarms')->assertSuccessful();
        $this->assertCount(1, $this->phones->sent, 'Each request is announced once.');
    }

    public function test_requests_that_came_in_together_make_one_notification(): void
    {
        Booking::factory()->count(3)->create();

        $this->artisan('cooltek:ring-alarms')->assertSuccessful();

        $this->assertCount(1, $this->phones->sent);
        $this->assertSame('3 new booking requests', $this->phones->sent[0]['message']['title']);
    }

    public function test_staff_bookings_old_requests_and_answered_ones_are_not_announced(): void
    {
        Booking::factory()->create(['source' => 'call']);
        Booking::factory()->create(['created_at' => now()->subMinutes(31)]);
        Booking::factory()->status(BookingStatus::Waitlisted)->create();
        Booking::factory()->scheduledOn(CarbonImmutable::tomorrow())->create();

        $this->artisan('cooltek:ring-alarms')->assertSuccessful();

        $this->assertSame([], $this->phones->sent);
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
