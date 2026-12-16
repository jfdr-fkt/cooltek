<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\StaffSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/** Online demo on a host such as Render: HTTPS behind the proxy, demo banner, demo seeding. */
class OnlineDemoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
    }

    /** @var array{server: ?string, env: ?string, putenv: string|false}|null */
    private ?array $proxiesBefore = null;

    protected function tearDown(): void
    {
        if ($this->proxiesBefore !== null) {
            ['server' => $server, 'env' => $env, 'putenv' => $putenv] = $this->proxiesBefore;

            if ($server === null) {
                unset($_SERVER['TRUSTED_PROXIES']);
            } else {
                $_SERVER['TRUSTED_PROXIES'] = $server;
            }

            if ($env === null) {
                unset($_ENV['TRUSTED_PROXIES']);
            } else {
                $_ENV['TRUSTED_PROXIES'] = $env;
            }

            putenv($putenv === false ? 'TRUSTED_PROXIES' : 'TRUSTED_PROXIES='.$putenv);
        }

        TrustProxies::flushState();

        parent::tearDown();
    }

    /**
     * Start the app again trusting these proxies, as the host's settings would. Written to all
     * three places PHP keeps settings ($_SERVER is read first), so a TRUSTED_PROXIES line in a
     * developer's .env cannot change the result.
     */
    private function trustProxies(string $proxies): void
    {
        $this->proxiesBefore ??= [
            'server' => $_SERVER['TRUSTED_PROXIES'] ?? null,
            'env' => $_ENV['TRUSTED_PROXIES'] ?? null,
            'putenv' => getenv('TRUSTED_PROXIES'),
        ];

        $_SERVER['TRUSTED_PROXIES'] = $proxies;
        $_ENV['TRUSTED_PROXIES'] = $proxies;
        putenv('TRUSTED_PROXIES='.$proxies);

        $this->refreshApplication();
    }

    private function actAsProduction(): void
    {
        $this->app['env'] = 'production';
    }

    /**
     * On the server every request starts in a fresh PHP process, but in tests the trusted
     * proxy list (static) survives from the previous request. Clear it to match the server.
     * Full http:// URLs are used because the test client otherwise reuses the last scheme.
     *
     * @param  array<string, string>  $headers
     */
    private function getAsNewProcess(string $url, array $headers = []): TestResponse
    {
        Request::setTrustedProxies([], 0);

        return $this->get($url, $headers);
    }

    private function assertRedirectsToHttps(TestResponse $response): void
    {
        $response->assertStatus(301);
        $this->assertStringStartsWith('https://', (string) $response->headers->get('Location'));
    }

    /** Same command as docker-entrypoint.sh (--force skips the production prompt). */
    private function seedDemoBookings(): void
    {
        $this->artisan('db:seed', ['--class' => DemoSeeder::class, '--force' => true])->run();
    }

    public function test_https_from_a_trusted_proxy_is_accepted_and_health_check_is_not_redirected(): void
    {
        $this->trustProxies('*');
        $this->actAsProduction();

        $this->getAsNewProcess('http://localhost/up')->assertOk();
        $this->assertRedirectsToHttps($this->getAsNewProcess('http://localhost/track'));
        $this->getAsNewProcess('http://localhost/track', ['X-Forwarded-Proto' => 'https'])->assertOk();
    }

    public function test_proxy_headers_are_ignored_when_no_proxy_is_trusted(): void
    {
        $this->actAsProduction();

        $this->assertRedirectsToHttps($this->getAsNewProcess('http://localhost/track', ['X-Forwarded-Proto' => 'https']));
    }

    public function test_plain_http_to_an_address_starting_with_two_slashes_stays_on_this_site(): void
    {
        $this->actAsProduction();

        $this->getAsNewProcess('http://localhost//attacker.example/?a=1')
            ->assertStatus(301)
            ->assertRedirect('https://localhost/attacker.example?a=1');
    }

    public function test_proxy_headers_cannot_make_the_sites_links_point_elsewhere(): void
    {
        $this->trustProxies('*');
        $this->actAsProduction();

        // Render's proxy passes these on from the visitor unchanged.
        $this->getAsNewProcess('http://localhost/track', [
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'attacker.example',
            'X-Forwarded-Port' => '8443',
            'X-Forwarded-Prefix' => '/attacker',
        ])
            ->assertOk()
            ->assertSee('https://localhost/manifest.webmanifest', false)
            ->assertDontSee('attacker', false)
            ->assertDontSee(':8443', false);
    }

    public function test_on_render_each_visitor_is_known_by_their_own_ip_which_they_cannot_fake(): void
    {
        preg_match('/key: TRUSTED_PROXIES\s+value: "([^"]+)"/', (string) file_get_contents(base_path('render.yaml')), $setting);
        $this->trustProxies($setting[1]);
        Route::get('/visitor-ip', fn (Request $request): string => (string) $request->ip());

        // As it arrives on Render: what the visitor sent themselves, then their own IP added by
        // Cloudflare, then the Cloudflare server's IP added by Render's proxy (a private address).
        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.21.157.68'])
            ->getAsNewProcess('http://localhost/visitor-ip', ['X-Forwarded-For' => '203.0.113.9, 104.16.0.1, 198.51.100.7, 104.22.17.40']);

        $this->assertSame('198.51.100.7', $response->getContent());
    }

    public function test_an_address_with_a_slash_at_the_end_moves_to_the_same_page_of_this_site(): void
    {
        $this->trustProxies('*');
        $this->actAsProduction();
        $behindProxy = ['X-Forwarded-Proto' => 'https'];

        $this->getAsNewProcess('http://localhost/book/?service=1', $behindProxy)
            ->assertStatus(301)
            ->assertRedirect('https://localhost/book?service=1');
        // (The test client drops a slash at the very end of an address, so a query follows it here.)
        $this->getAsNewProcess('http://localhost//attacker.example/?a=1', $behindProxy)
            ->assertStatus(301)
            ->assertRedirect('https://localhost/attacker.example?a=1');
        $this->getAsNewProcess('http://localhost/track', $behindProxy)->assertOk();
    }

    public function test_demo_banner_and_noindex_show_only_on_the_demo(): void
    {
        $this->get(route('home'))->assertDontSee('Demo for a school project');

        config(['cooltek.demo.enabled' => true]);

        $this->get(route('home'))
            ->assertSee('Demo for a school project')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_demo_staff_accounts_use_the_shared_demo_password(): void
    {
        config(['cooltek.demo.enabled' => true, 'cooltek.demo.staff_password' => 'Cooltek-demo-2026']);

        $this->seed(StaffSeeder::class);

        $admin = User::where('contact_number', '09170000001')->sole();
        $this->assertTrue(Hash::check('Cooltek-demo-2026', $admin->password_hash));
        $this->assertFalse($admin->must_change_password);
    }

    public function test_weak_demo_password_is_refused(): void
    {
        config(['cooltek.demo.enabled' => true, 'cooltek.demo.staff_password' => 'password']);

        $this->expectException(RuntimeException::class);
        $this->seed(StaffSeeder::class);
    }

    public function test_demo_password_is_ignored_outside_the_demo(): void
    {
        config(['cooltek.demo.staff_password' => 'Cooltek-demo-2026']);

        $this->seed(StaffSeeder::class);

        $admin = User::where('contact_number', '09170000001')->sole();
        $this->assertFalse(Hash::check('Cooltek-demo-2026', $admin->password_hash));
        $this->assertTrue($admin->must_change_password);
    }

    public function test_demo_bookings_need_demo_mode_in_production_and_are_added_once(): void
    {
        $this->seed(StaffSeeder::class);
        $this->actAsProduction();

        $refused = false;
        try {
            $this->seedDemoBookings();
        } catch (RuntimeException) {
            $refused = true;
        }
        $this->assertTrue($refused, 'DemoSeeder ran in production without demo mode.');
        $this->assertSame(0, Booking::count());

        config(['cooltek.demo.enabled' => true]);
        $this->seedDemoBookings();
        $count = Booking::count();
        $this->seedDemoBookings();

        $this->assertGreaterThan(0, $count);
        $this->assertSame($count, Booking::count());
    }
}
