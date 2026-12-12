<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PasswordController extends Controller
{
    public function edit(Request $request): View
    {
        return view('auth.password', ['forced' => $request->user()->must_change_password]);
    }

    public function update(UpdatePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->password_hash = $request->validated('password'); // hashed by the model cast
        $user->must_change_password = false;
        $user->save();

        $request->session()->regenerate();
        ActivityLogger::log('auth.password_changed', 'auth', $user->user_id, null, null, $user);

        return redirect()
            ->to($user->isAdmin() ? route('admin.today') : route('tech.jobs.index'))
            ->with('status', __('Your password was changed.'));
    }
}
