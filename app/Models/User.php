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
    ];

    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'push_subscription' => 'encrypted',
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
