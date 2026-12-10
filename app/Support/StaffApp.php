<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The Cooltek Staff Android app: a native shell that opens the staff pages and rings job alarms
 * itself. It adds a marker to its user agent so pages can show the app's own settings instead of
 * the browser's. The marker only changes what is shown, never what anyone is allowed to do.
 */
class StaffApp
{
    public const USER_AGENT_MARKER = 'CooltekStaffApp/';

    /** Is this page being opened inside the staff app? */
    public static function inApp(?Request $request = null): bool
    {
        $request ??= request();

        return str_contains((string) $request->userAgent(), self::USER_AGENT_MARKER);
    }

    /** Is this an Android phone's browser (where the app can be installed)? */
    public static function onAndroid(?Request $request = null): bool
    {
        $request ??= request();

        return str_contains((string) $request->userAgent(), 'Android') && ! self::inApp($request);
    }

    /** Where the Android app (APK) can be downloaded, or null when it is not published yet. */
    public static function downloadUrl(): ?string
    {
        $url = (string) config('cooltek.staff_app.download_url');

        return str_starts_with($url, 'https://') ? $url : null;
    }

    /**
     * The first 16 hex digits of the SHA-256 of this person's app token, so the app can tell
     * whether the server already has its current token without the token itself being shown.
     */
    public static function tokenFingerprint(?string $hash): string
    {
        return $hash ? substr($hash, 0, 16) : '';
    }
}
