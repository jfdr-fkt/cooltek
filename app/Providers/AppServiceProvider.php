<?php

namespace App\Providers;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\AppPushSender;
use App\Services\FcmSender;
use App\Services\PushSender;
use App\Services\WebPushSender;
use App\Support\DateLanguage;
use App\Support\PhoneNumber;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Job alarms go out through Web Push (browsers) and Firebase (the staff app); tests swap in fakes.
        $this->app->singleton(PushSender::class, WebPushSender::class);
        $this->app->singleton(AppPushSender::class, FcmSender::class);
    }

    public function boot(): void
    {
        $production = $this->app->isProduction();

        // Development guard rails: fail loudly on N+1 queries (lazy loading),
        // on attributes that are silently dropped, and on typos in attribute names.
        Model::shouldBeStrict(! $production);

        // Block migrate:fresh, db:wipe and similar commands on the live server.
        DB::prohibitDestructiveCommands($production);

        // Generate https:// links in production.
        URL::forceHttps($production);

        // Day and month names in Bisaya and Filipino (the language button, SetLocale).
        DateLanguage::register();

        $this->configureTrustedProxies();

        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        $this->configureRateLimiting();
        $this->shareStaffNavigationCounts();
    }

    /**
     * Trust X-Forwarded-* headers only from the configured hosting proxy, so HTTPS is
     * detected behind it and rate limits use the visitor's IP instead of the proxy's.
     *
     * Only the visitor's IP (For) and HTTPS (Proto) are taken from the proxy. The site's own
     * address (Host, Port, Prefix) never is: some proxies pass those headers on from the visitor
     * unchanged, and links built from them would point to any site the visitor names.
     */
    private function configureTrustedProxies(): void
    {
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        $proxies = config('cooltek.security.trusted_proxies');

        if (is_string($proxies) && $proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
    }

    /** Red number on the "Requests" tab: one indexed COUNT, only for administrators. */
    private function shareStaffNavigationCounts(): void
    {
        View::composer('layouts.staff', function (\Illuminate\View\View $view): void {
            $user = auth()->user();

            $view->with('pendingRequestCount', $user?->isAdmin()
                ? Booking::query()->where('status', BookingStatus::Pending)->count()
                : 0);
        });
    }

    private function configureRateLimiting(): void
    {
        $tooMany = fn (string $message) => fn (Request $request, array $headers) => back()
            ->withInput($request->except(['password', '_started', 'website']))
            ->withErrors(['form' => $message])
            ->withHeaders($headers);

        // Booking requests: stops a script from flooding the schedule.
        RateLimiter::for('booking', fn (Request $request) => [
            Limit::perMinutes(10, 5)->by('ip:'.$request->ip())
                ->response($tooMany(__('Too many requests from this device. Please wait a few minutes.'))),
            Limit::perDay(5)->by('phone:'.PhoneNumber::normalize((string) $request->input('contact_number')))
                ->response($tooMany(__('This mobile number already sent several requests today. Please call the shop.'))),
        ]);

        // Tracking, data requests: stops guessing reference codes or phone numbers.
        RateLimiter::for('lookup', fn (Request $request) => Limit::perMinute(6)->by('ip:'.$request->ip())
            ->response($tooMany(__('Too many attempts. Please wait a minute and try again.'))));

        // The language button: plenty for someone trying each language, nothing for a script.
        RateLimiter::for('language', fn (Request $request) => Limit::perMinute(30)->by('ip:'.$request->ip())
            ->response($tooMany(__('Too many requests from this device. Please wait a minute.'))));

        // Turning alarms on and test alarms: a person needs a few tries, a script gets nowhere.
        RateLimiter::for('alarms', fn (Request $request) => Limit::perMinute(10)->by('user:'.$request->user()?->getAuthIdentifier()));

        // Aircon QR pages: generous for people scanning, but a script cannot hammer the code lookup.
        RateLimiter::for('sticker', fn (Request $request) => Limit::perMinute(30)->by('ip:'.$request->ip()));

        // Staff login has its own per-account lockout (see LoginRequest); this caps a single device.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by('ip:'.$request->ip()));
    }
}
