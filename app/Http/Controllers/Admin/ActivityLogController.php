<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** S15 Activity Log: who changed what and when. Read-only. */
class ActivityLogController extends Controller
{
    public const MODULES = ['auth', 'bookings', 'customers', 'jobs', 'stickers', 'settings', 'staff', 'privacy'];

    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'user_id' => ['nullable', 'integer'],
            'module' => ['nullable', 'in:'.implode(',', self::MODULES)],
        ]);

        $logs = ActivityLog::query()
            ->with('user:user_id,full_name')
            ->when($filters['date'] ?? null, fn ($q, $date) => $q->whereBetween('logged_at', [$date.' 00:00:00', $date.' 23:59:59']))
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['module'] ?? null, fn ($q, $module) => $q->where('module', $module))
            ->orderByDesc('log_id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.activity', [
            'logs' => $logs,
            'filters' => $filters,
            'users' => User::orderBy('full_name')->get(['user_id', 'full_name']),
            'modules' => self::MODULES,
        ]);
    }
}
