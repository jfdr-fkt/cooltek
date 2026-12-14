<?php

use App\Http\Controllers\AlarmController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Public\SecurityTxtController;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\NoStore;
use App\Http\Middleware\PreventRequestForgery;
use App\Http\Middleware\ProtectFromBots;
use App\Http\Middleware\RemoveTrailingSlash;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as FrameworkPreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        // Plain answers for machines (the host's health check, security.txt): outside the web
        // group, so they start no session and set no cookies.
        then: function (): void {
            Route::get('/up', HealthController::class)->name('health');
            Route::get('/.well-known/security.txt', SecurityTxtController::class)->name('security-txt');
            // Kept by the service worker for when a phone has no signal.
            Route::view('/offline', 'public.offline')->name('offline');

            // "On it" tapped on a job alarm notification: the signed, expiring link is the proof.
            Route::post('/alarms/{reminder}/on-it', [AlarmController::class, 'quick'])
                ->middleware(['signed', 'throttle:sticker', SubstituteBindings::class])
                ->name('alarms.quick');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Appended, so it runs after TrustProxies: behind a hosting proxy, HTTPS is only known
        // once the proxy's X-Forwarded-Proto header has been trusted.
        $middleware->append(ForceHttps::class);
        $middleware->append(SecurityHeaders::class);
        // After SecurityHeaders, so its redirect carries them too.
        $middleware->append(RemoveTrailingSlash::class);

        // Same check of form posts, without the script-readable XSRF-TOKEN cookie (see the class).
        $middleware->web(replace: [FrameworkPreventRequestForgery::class => PreventRequestForgery::class]);
        // After the session starts, so a logged-in staff member's saved language can be read.
        $middleware->web(append: [SetLocale::class]);

        $middleware->alias([
            'role' => EnsureRole::class,
            'password.changed' => EnsurePasswordChanged::class,
            'nostore' => NoStore::class,
            'bots' => ProtectFromBots::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->isAdmin()
            ? route('admin.today')
            : route('tech.jobs.index'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never send passwords or tokens to the log when validation fails.
        $exceptions->dontFlash(['password', 'current_password', 'password_confirmation', '_started']);

        // There is no API: errors are JSON only for a request that asks for JSON.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->expectsJson());

        // A form left open until its session ended: back to the same form with what was typed and a
        // note, instead of a dead-end "Page expired". Only back to a page of this site; a post that
        // came from elsewhere (a forgery) still gets the plain 419 page.
        // (The framework has already turned the token error into a 419 by the time this runs.)
        $exceptions->render(function (HttpException $e, Request $request) {
            $previous = url()->previous();

            if (! $e->getPrevious() instanceof TokenMismatchException
                || $request->expectsJson()
                || parse_url($previous, PHP_URL_HOST) !== $request->getHost()) {
                return null;
            }

            // The flash banner shows on every page (partials/flash), whatever form it was.
            return redirect()->to($previous)
                ->withInput($request->except(['password', 'current_password', 'password_confirmation', '_token', '_started', 'website']))
                ->with('error', 'This page was open for a long time, so it expired. Nothing was sent. Please press the button again.');
        });
    })->create();
