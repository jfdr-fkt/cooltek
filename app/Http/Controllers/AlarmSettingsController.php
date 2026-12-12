<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use App\Services\AlarmService;
use App\Services\AppPushSender;
use App\Services\PushSender;
use App\Services\WebPushSender;
use App\Support\StaffApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Job alarms on this phone": each staff member turns alarms on for the phone they carry. The
 * browser gives a push address and keys (a subscription); the Cooltek Staff app gives a Firebase
 * token. Both are stored encrypted, one of each per person.
 */
class AlarmSettingsController extends Controller
{
    public function edit(Request $request, PushSender $push, AppPushSender $staffApp): View
    {
        $inApp = StaffApp::inApp($request);

        return view('staff.alarms', [
            'inApp' => $inApp,
            'publicKey' => config('cooltek.push.public_key'),
            'ready' => $inApp ? $staffApp->isConfigured() : $push->isConfigured(),
            'hasPhone' => $inApp ? $request->user()->appPushToken() !== null : $request->user()->pushSubscription() !== null,
            'lead' => (int) config('cooltek.alarms.lead_minutes'),
            'repeat' => (int) config('cooltek.alarms.repeat_minutes'),
        ]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1000', 'url:https'],
            'keys.p256dh' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-=]+$/'],
            'keys.auth' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-=]+$/'],
        ]);

        // The server will send to this address, so only the browsers' own push services are accepted.
        if (! WebPushSender::allowedEndpoint($data['endpoint'])) {
            return response()->json(['message' => 'This browser\'s push service is not supported.'], 422);
        }

        $request->user()->forceFill(['push_subscription' => json_encode([
            'endpoint' => $data['endpoint'],
            'keys' => ['p256dh' => $data['keys']['p256dh'], 'auth' => $data['keys']['auth']],
        ])])->save();

        ActivityLogger::log('alarms.phone_added', 'staff', $request->user()->user_id, null, ['push_host' => parse_url($data['endpoint'], PHP_URL_HOST)]);

        return response()->json(['ok' => true]);
    }

    /**
     * The staff app hands over its Firebase installation ID (app.js asks the app for it on staff
     * pages). Google only delivers to an ID the app registered, so a made-up one reaches no phone.
     */
    public function registerApp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:4096', 'regex:/^[A-Za-z0-9_:\-]+$/'],
        ]);

        $request->user()->useAppPushToken($data['token']);

        ActivityLogger::log('alarms.app_added', 'staff', $request->user()->user_id);

        return response()->json(['ok' => true, 'fingerprint' => StaffApp::tokenFingerprint($request->user()->app_push_token_hash)]);
    }

    /**
     * The staff app checks in (app.js, at most once a minute): what the phone allows, which the
     * Staff page shows the administrator, and back go this person's coming alarms, which the app
     * keeps so they ring even when the server's alarm does not arrive.
     */
    public function checkIn(Request $request, AlarmService $alarms): JsonResponse
    {
        $data = $request->validate([
            'notifications' => ['required', 'boolean'],
            'fullScreen' => ['required', 'boolean'],
            'background' => ['required', 'boolean'],
            // Null on phones without an auto-start setting.
            'autostart' => ['present', 'nullable', 'boolean'],
            'version' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-]+$/'],
            'backups' => ['nullable', 'integer', 'between:0,50'],
        ]);

        $user = $request->user();
        $status = [
            'notifications' => (bool) $data['notifications'],
            'fullScreen' => (bool) $data['fullScreen'],
            'background' => (bool) $data['background'],
            'autostart' => $data['autostart'] === null ? null : (bool) $data['autostart'],
            'version' => $data['version'] ?? null,
            'backups' => (int) ($data['backups'] ?? 0),
        ];

        // Written when something changed, else at most every 10 minutes (to show when it was last seen).
        if ($user->app_status !== $status || $user->app_checked_at === null || $user->app_checked_at->lt(now()->subMinutes(10))) {
            $user->forceFill(['app_status' => $status, 'app_checked_at' => now()])->save();
        }

        return response()->json(['alarms' => $alarms->scheduleFor($user)]);
    }

    public function unsubscribe(Request $request): RedirectResponse|JsonResponse
    {
        $request->user()->forceFill(['push_subscription' => null])->save();

        ActivityLogger::log('alarms.phone_removed', 'staff', $request->user()->user_id);

        return $request->expectsJson()
            ? response()->json(['ok' => true])
            : redirect()->route('alarms.edit')->with('status', __('Alarms are off for this phone.'));
    }

    public function test(Request $request, AlarmService $alarms): RedirectResponse
    {
        return redirect()->route('alarms.edit')->with(...match ($alarms->test($request->user())) {
            'sent' => ['status', __('Test alarm sent. It should show on your phone in a few seconds.')],
            'expired' => ['error', __('This phone stopped accepting alarms. Turn them on again below.')],
            'none' => ['error', StaffApp::inApp($request) ? __('The app is still connecting to Cooltek. Try again in a few seconds.') : __('Turn on alarms for this phone first.')],
            default => ['error', __('The test alarm could not be sent. Try again in a minute.')],
        });
    }
}
