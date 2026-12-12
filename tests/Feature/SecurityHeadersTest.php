<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_are_sent(): void
    {
        $this->seedReferenceData();

        $response = $this->get('/')->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeaderMissing('X-Powered-By');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        // The only outside source: map pictures for the booking map. Location only for this site, after the phone asks.
        $this->assertStringContainsString("img-src 'self' data: https://tile.openstreetmap.org;", $csp);
        $this->assertStringContainsString('geolocation=(self)', $response->headers->get('Permissions-Policy'));
        $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'));
        // Only features every browser knows, so none logs a header error on every page.
        $this->assertStringNotContainsString('browsing-topics', $response->headers->get('Permissions-Policy'));
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9+\/=]+'/", $csp);
    }

    public function test_error_pages_do_not_leak_details(): void
    {
        $this->get('/does-not-exist')->assertNotFound()->assertDontSee('Symfony')->assertDontSee('vendor');
    }

    public function test_session_cookie_is_http_only(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
    }

    public function test_only_the_http_only_session_cookie_is_set_and_it_does_not_name_the_framework(): void
    {
        $this->seedReferenceData();

        $response = $this->get('/book')->assertOk()->assertCookieMissing('XSRF-TOKEN');
        $this->assertSame(['cooltek_session'], array_map(fn ($cookie) => $cookie->getName(), $response->headers->getCookies()));

        // On HTTPS the cookie takes the __Host- prefix (Secure, whole site, this host only).
        $environment = Env::getRepository();
        $original = $environment->get('SESSION_SECURE_COOKIE');
        try {
            $environment->set('SESSION_SECURE_COOKIE', 'true');
            $this->assertSame('__Host-cooltek_session', (require config_path('session.php'))['cookie']);
        } finally {
            $original === null
                ? $environment->clear('SESSION_SECURE_COOKIE')
                : $environment->set('SESSION_SECURE_COOKIE', $original);
        }
    }

    public function test_machine_endpoints_answer_plainly_without_cookies(): void
    {
        $health = $this->get('/up')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        $this->assertSame('OK', $health->getContent());
        $this->assertSame([], $health->headers->getCookies());

        config(['app.url' => 'https://cooltek.example', 'cooltek.business.phone' => '0917 123 4567']);
        $txt = $this->get('/.well-known/security.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        $this->assertStringContainsString("Contact: tel:+639171234567\n", $txt->getContent());
        $this->assertStringContainsString("Canonical: https://cooltek.example/.well-known/security.txt\n", $txt->getContent());
        $this->assertMatchesRegularExpression('/^Expires: (\S+)$/m', $txt->getContent());
        preg_match('/^Expires: (\S+)$/m', $txt->getContent(), $expires);
        $this->assertTrue(now()->lt($expires[1]), 'security.txt must not be expired.');
    }

    public function test_every_error_uses_the_sites_own_page(): void
    {
        // A wrong method (405) has no page of its own: the 4xx fallback, not the framework's stock page.
        $this->delete('/book')->assertStatus(405)->assertSee('That did not work')->assertDontSee('An Error Occurred');

        // There is no API, so /api/... is an ordinary "not found" page, not framework-shaped JSON.
        $this->get('/api/user')->assertNotFound()->assertSee('Page not found')->assertDontSee('could not be found');
    }
}
