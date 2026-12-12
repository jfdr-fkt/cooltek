<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RecordStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\PhoneNumber;
use App\Support\TemporaryPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Staff accounts (part of S14). New accounts and password resets get a one-time
 * temporary password that must be changed at the first login.
 */
class StaffController extends Controller
{
    public function index(): View
    {
        return view('admin.staff', [
            'staff' => User::orderByRaw("case when role = 'admin' then 0 else 1 end")->orderBy('full_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['contact_number' => PhoneNumber::normalize($request->input('contact_number'))]);

        $data = $request->validate([
            'full_name' => ['required', 'string', 'min:2', 'max:100'],
            'contact_number' => ['required', 'regex:'.PhoneNumber::PATTERN, Rule::unique('users', 'contact_number')],
            'role' => ['required', Rule::enum(UserRole::class)],
        ], ['contact_number.regex' => __('Enter an 11-digit mobile number (09XXXXXXXXX).')]);

        $temporary = TemporaryPassword::generate();

        $user = User::create($data + [
            'password_hash' => $temporary,
            'status' => RecordStatus::Active,
            'must_change_password' => true,
        ]);

        ActivityLogger::log('staff.created', 'staff', $user->user_id, null, ['role' => $user->role]);

        return back()->with('temporary_password', ['name' => $user->full_name, 'password' => $temporary]);
    }

    public function toggle(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', __('You cannot deactivate your own account.'));
        }

        $next = $user->isActive() ? RecordStatus::Inactive : RecordStatus::Active;

        if ($next === RecordStatus::Inactive && $user->isAdmin()
            && User::active()->where('role', UserRole::Admin)->count() <= 1) {
            return back()->with('error', __('At least one administrator must stay active.'));
        }

        $old = ['status' => $user->status];
        $user->status = $next;
        $user->save();

        // End the deactivated person's sessions right away.
        if ($next === RecordStatus::Inactive) {
            DB::table('sessions')->where('user_id', $user->user_id)->delete();
        }

        ActivityLogger::log('staff.status_changed', 'staff', $user->user_id, $old, ['status' => $next]);

        return back()->with('status', __(':name is now :status.', ['name' => $user->full_name, 'status' => $next->label()]));
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', __('Use "Change password" for your own account.'));
        }

        $temporary = $user->resetToTemporaryPassword();

        ActivityLogger::log('staff.password_reset', 'staff', $user->user_id);

        return back()->with('temporary_password', ['name' => $user->full_name, 'password' => $temporary]);
    }
}
