<?php

namespace App\Http\Requests\Auth;

use App\Enums\RecordStatus;
use App\Services\ActivityLogger;
use App\Support\PhoneNumber;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Staff login with a per-account lockout: after 5 wrong passwords for the same
 * number from the same device, login is blocked for 60 seconds (and longer on
 * repeated lockouts). The error message never says whether the number exists.
 */
class LoginRequest extends FormRequest
{
    private const MAX_ATTEMPTS = 5;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['contact_number' => PhoneNumber::normalize($this->input('contact_number'))]);
    }

    public function rules(): array
    {
        return [
            'contact_number' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $credentials = [
            'contact_number' => $this->string('contact_number')->toString(),
            'password' => $this->string('password')->toString(),
            'status' => RecordStatus::Active->value,
        ];

        if (! Auth::attempt($credentials)) {
            // Lock out longer each time the limit is reached again (within an hour): 1, 5, then 15 minutes.
            $lockouts = RateLimiter::attempts($this->lockoutKey());
            RateLimiter::hit($this->throttleKey(), match (true) {
                $lockouts >= 2 => 900,
                $lockouts === 1 => 300,
                default => 60,
            });

            ActivityLogger::log('auth.login_failed', 'auth');

            // Count a lockout once, at the moment the limit is reached (not on every blocked try).
            if (RateLimiter::attempts($this->throttleKey()) === self::MAX_ATTEMPTS) {
                RateLimiter::hit($this->lockoutKey(), 3600);
                event(new Lockout($this));
                ActivityLogger::log('auth.lockout', 'auth');
            }

            throw ValidationException::withMessages([
                'contact_number' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        RateLimiter::clear($this->lockoutKey());
    }

    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'contact_number' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    private function throttleKey(): string
    {
        return 'login:'.Str::transliterate($this->string('contact_number')->lower().'|'.$this->ip());
    }

    private function lockoutKey(): string
    {
        return 'login-lockouts:'.$this->string('contact_number')->lower();
    }
}
