<?php

namespace Tests\Feature;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** What people see when something goes wrong: calm pages of the site's own, nothing technical. */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
    }

    public function test_an_unexpected_error_shows_a_calm_page_and_no_details(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_test/boom', fn () => throw new RuntimeException('secret-detail-123 in /var/www/html'));

        $this->get('/_test/boom')
            ->assertStatus(500)
            ->assertSee('Something went wrong')
            ->assertSee('call the shop')
            ->assertDontSee('secret-detail-123')
            ->assertDontSee('RuntimeException')
            ->assertDontSee('/var/www');
    }

    public function test_an_expired_form_goes_back_to_itself_with_what_was_typed(): void
    {
        // Tests skip the form check; act like a real site for this one.
        $this->app->detectEnvironment(fn () => 'local');

        $this->from(route('track.create'))
            ->post(route('track.lookup'), ['reference_code' => 'CT-4F9K2Q', 'contact_number' => '09171234567'])
            ->assertRedirect(route('track.create'))
            ->assertSessionHas('error', 'This page was open for a long time, so it expired. Nothing was sent. Please press the button again.')
            ->assertSessionHasInput('reference_code', 'CT-4F9K2Q');

        // A post from another site (a forgery) is not sent back there: it gets the plain page.
        $this->from('https://evil.example/form')
            ->post(route('track.lookup'), ['reference_code' => 'CT-4F9K2Q'])
            ->assertStatus(419)
            ->assertSee('Page expired');
    }

    public function test_too_many_requests_get_the_sites_page(): void
    {
        RateLimiter::for('sticker', fn () => Limit::perMinute(1)->by('test'));
        $code = Str::random(24);

        $this->get('/u/'.$code)->assertNotFound();
        $this->get('/u/'.$code)->assertStatus(429)->assertSee('Too many attempts')->assertSee('Go to the booking page');
    }

    public function test_the_staff_login_is_for_staff_with_a_way_back_for_customers(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Back to Cooltek')
            ->assertDontSee('href="'.route('booking.create').'"', false)
            ->assertDontSee('href="tel:', false);
    }

    public function test_the_staff_login_in_the_staff_app_has_no_customer_links(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 15) Chrome/131.0 Mobile CooltekStaffApp/1.0')
            ->get(route('login'))
            ->assertOk()
            ->assertSee('Staff login')
            ->assertDontSee('Back to Cooltek')
            ->assertDontSee('href="'.route('track.create').'"', false);
    }
}
