<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

/**
 * The language button on every page: remembers the choice on this phone for a year, and on a
 * staff member's account too, so their other devices and their job alarm notifications follow it.
 */
class LanguageController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $locale = $request->validate([
            'locale' => ['required', 'string', Rule::in(array_keys(config('cooltek.locales')))],
        ])['locale'];

        Cookie::queue(Cookie::make(SetLocale::COOKIE, $locale, 60 * 24 * 365));

        $request->user()?->forceFill(['locale' => $locale])->save();

        return back();
    }
}
