<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows each page in the visitor's language (config cooltek.locales): a logged-in staff member's
 * saved choice, else the choice remembered on this phone (cookie), else the phone's own language
 * setting when it is one of ours, else English. Chosen with the language button (LanguageController).
 */
class SetLocale
{
    public const COOKIE = 'cooltek_lang';

    public function handle(Request $request, Closure $next): Response
    {
        $locales = array_keys(config('cooltek.locales'));
        $chosen = $request->user()?->locale ?? $request->cookie(self::COOKIE);

        app()->setLocale(in_array($chosen, $locales, true)
            ? $chosen
            : ($request->getPreferredLanguage($locales) ?? 'en'));

        return $next($request);
    }
}
