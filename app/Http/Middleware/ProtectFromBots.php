<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bot protection for public forms, without a third-party CAPTCHA (no tracking
 * scripts, nothing for the customer to solve):
 *
 *  1. Honeypot: a hidden "website" field that people never see. Bots fill it in.
 *  2. Time trap: the form carries an encrypted timestamp. A form sent in under
 *     3 seconds (too fast for a person) or older than 2 hours is rejected.
 *
 * Rate limiting on the same routes stops repeated attempts.
 * The fields are printed by the <x-bot-trap /> Blade component.
 */
class ProtectFromBots
{
    public const HONEYPOT = 'website';

    public const TIMESTAMP = '_started';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->filled(self::HONEYPOT) || ! $this->timingIsHuman($request->input(self::TIMESTAMP))) {
            throw ValidationException::withMessages([
                'form' => __('We could not send the form. Please wait a few seconds and try again.'),
            ]);
        }

        return $next($request);
    }

    public static function token(): string
    {
        return Crypt::encryptString((string) now()->getTimestamp());
    }

    private function timingIsHuman(mixed $token): bool
    {
        if (! is_string($token) || $token === '') {
            return false;
        }

        try {
            $started = (int) Crypt::decryptString($token);
        } catch (DecryptException) {
            return false;
        }

        $elapsed = now()->getTimestamp() - $started;

        return $elapsed >= (int) config('cooltek.booking.min_form_seconds')
            && $elapsed <= (int) config('cooltek.booking.max_form_minutes') * 60;
    }
}
