<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table 8.15 activity_logs. Rows are append-only; nothing in the app edits or deletes them,
 * except that their IP addresses are deleted after 90 days (cooltek:clear-old-ips).
 */
class ActivityLog extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'log_id';

    protected $fillable = ['user_id', 'action', 'module', 'record_id', 'old_value', 'new_value', 'ip_address', 'logged_at'];

    protected function casts(): array
    {
        return [
            'logged_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
