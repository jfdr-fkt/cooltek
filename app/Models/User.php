<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Enums\UserRole;
use App\Support\TemporaryPassword;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Staff account (Administrator or Technician). Table 8.2.
 *
 * @property int $user_id
 * @property string $full_name
 * @property string $contact_number
 * @property UserRole $role
 * @property RecordStatus $status
 * @property bool $must_change_password
 * @property array{notifications?: bool, fullScreen?: bool, background?: bool, autostart?: bool|null, version?: string|null, backups?: int}|null $app_status
 * @property Carbon|null $app_checked_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $primaryKey = 'user_id';

    /** Passwords are stored as bcrypt hashes in password_hash (never plain text). */
    protected $authPasswordName = 'password_hash';

    /** "Remember me" is not offered: staff phones may be shared or lost. */
    protected $rememberTokenName = '';

    protected $fillable = [
        'full_name',
        'contact_number',
        'password_hash',
        'role',
        'status',
        'must_change_password',
    ];

    protected $hidden = [
        'password_hash',
        'push_subscription',
        'app_push_token',
        'app_push_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'push_subscription' => 'encrypted',
            'app_push_token' => 'encrypted',
            'app_status' => 'array',
            'app_checked_at' => 'datetime',
            'role' => UserRole::class,
            'status' => RecordStatus::class,
            'must_change_password' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * This person's phone for job alarms (a Web Push subscription), or null.
     *
     * @return array{endpoint: string, keys: array{p256dh: string, auth: string}}|null
     */
    public function pushSubscription(): ?array
    {
        $subscription = $this->push_subscription ? json_decode($this->push_subscription, true) : null;

        return is_array($subscription) && isset($subscription['endpoint'], $subscription['keys']['p256dh'], $subscription['keys']['auth'])
            ? $subscription
            : null;
    }

    /** The Cooltek Staff app on this person's phone (its Firebase installation ID), or null. */
    public function appPushToken(): ?string
    {
        return filled($this->app_push_token) ? $this->app_push_token : null;
    }

    /**
     * Ring this phone's app for this person. The same phone under another account is let go
     * first: one phone rings for whoever logged in on it last.
     */
    public function useAppPushToken(string $token): void
    {
        $hash = hash('sha256', $token);

        DB::transaction(function () use ($token, $hash) {
            self::query()->where('app_push_token_hash', $hash)->whereKeyNot($this->user_id)
                ->update(['app_push_token' => null, 'app_push_token_hash' => null, 'app_status' => null, 'app_checked_at' => null]);

            $this->forceFill(['app_push_token' => $token, 'app_push_token_hash' => $hash])->save();
        });
    }

    /** Stop ringing the app (logged out on that phone, or the app was removed). What it last reported goes too. */
    public function forgetAppPushToken(): void
    {
        $this->forceFill(['app_push_token' => null, 'app_push_token_hash' => null, 'app_status' => null, 'app_checked_at' => null])->save();
    }

    public function isActive(): bool
    {
        return $this->status === RecordStatus::Active;
    }

    public function assignedBookings(): BelongsToMany
    {
        return $this->belongsToMany(Booking::class, 'job_assignments', 'technician_id', 'booking_id')
            ->withPivot('assigned_at');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', RecordStatus::Active);
    }

    /**
     * Replace the password with a new temporary one that must be changed at the
     * next login, and end the person's open sessions. Returns the plain password
     * so it can be shown once.
     */
    public function resetToTemporaryPassword(): string
    {
        $temporary = TemporaryPassword::generate();

        $this->password_hash = $temporary;
        $this->must_change_password = true;
        $this->save();

        DB::table('sessions')->where('user_id', $this->user_id)->delete();

        return $temporary;
    }

    /** First name only, e.g. for the customer tracking page. */
    public function firstName(): string
    {
        return strtok($this->full_name, ' ') ?: $this->full_name;
    }
}
