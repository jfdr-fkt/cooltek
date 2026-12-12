<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\ActivityLogger;
use App\Support\StaffApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** S4 Staff Login. Customers never log in. */
class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // New session ID after login prevents session fixation.
        $request->session()->regenerate();

        $user = $request->user();
        ActivityLogger::log('auth.login', 'auth', $user->user_id, null, null, $user);

        // A language picked on this phone before logging in becomes the account's, so alarms use it too.
        $picked = (string) $request->cookie(SetLocale::COOKIE);
        if ($user->locale === null && array_key_exists($picked, config('cooltek.locales'))) {
            $user->forceFill(['locale' => $picked])->save();
        }

        if ($user->must_change_password) {
            return redirect()->route('password.edit');
        }

        return redirect()->intended($user->isAdmin() ? route('admin.today') : route('tech.jobs.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user) {
            ActivityLogger::log('auth.logout', 'auth', $user->user_id, null, null, $user);

            // Logged out in the staff app: that phone stops ringing for this person.
            if (StaffApp::inApp($request)) {
                $user->forgetAppPushToken();
            }
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', __('You are logged out.'));
    }
}
