<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Writes the audit trail (Table 8.15). Every staff decision and every customer
 * action that changes data goes through here.
 *
 * Personal data is never written to the log: values under sensitive keys are
 * replaced with "[hidden]" so the log itself does not become a privacy leak.
 * The one exception, the IP address, is deleted after 90 days (cooltek:clear-old-ips).
 */
class ActivityLogger
{
    private const SENSITIVE_KEYS = [
        'password', 'password_hash', 'contact_number', 'address', 'service_address', 'location_pin',
        'payment_reference', 'push_subscription', 'details', 'full_name',
    ];

    public static function log(
        string $action,
        string $module,
        ?int $recordId = null,
        ?array $old = null,
        ?array $new = null,
        ?User $user = null,
    ): void {
        $user ??= Auth::user();

        ActivityLog::create([
            'user_id' => $user?->getKey(),
            'action' => $action,
            'module' => $module,
            'record_id' => $recordId,
            'old_value' => $old === null ? null : self::encode($old),
            'new_value' => $new === null ? null : self::encode($new),
            'ip_address' => request()?->ip(),
            'logged_at' => now(),
        ]);
    }

    private static function encode(array $values): string
    {
        foreach ($values as $key => $value) {
            if (in_array($key, self::SENSITIVE_KEYS, true) && $value !== null) {
                $values[$key] = '[hidden]';
            } elseif ($value instanceof \BackedEnum) {
                $values[$key] = $value->value;
            } elseif ($value instanceof \DateTimeInterface) {
                $values[$key] = $value->format('Y-m-d H:i');
            }
        }

        return json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
