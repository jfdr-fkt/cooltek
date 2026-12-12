<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FollowupStatus;
use App\Http\Controllers\Controller;
use App\Models\Followup;
use App\Services\FollowupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** S11 Follow-up Call List: who to call this week, and how each call went. */
class FollowupController extends Controller
{
    public function __construct(private readonly FollowupService $followups) {}

    public function index(Request $request): View
    {
        $this->followups->refresh();
        $done = $request->query('tab') === 'done';

        $calls = Followup::query()
            ->with(['unit.customer', 'unit.warranties', 'booking.customer', 'booking.services', 'handledBy:user_id,full_name'])
            ->when(
                $done,
                fn ($query) => $query->where('status', '!=', FollowupStatus::Pending)->where('handled_at', '>=', now()->subDays(30))->orderByDesc('handled_at'),
                fn ($query) => $query->where('status', FollowupStatus::Pending)->orderBy('due_date'),
            )
            ->limit(100)
            ->get();

        return view('admin.followups.index', [
            'calls' => $calls,
            'done' => $done,
            'pendingCount' => $done ? Followup::query()->where('status', FollowupStatus::Pending)->count() : $calls->count(),
        ]);
    }

    public function update(Request $request, Followup $followup): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(FollowupStatus::class)->except([FollowupStatus::Pending])],
        ]);

        $status = FollowupStatus::from($data['status']);
        $this->followups->handle($followup, $status, $request->user());

        return redirect()->route('admin.followups.index')
            ->with('status', __(':name marked :status.', ['name' => $followup->customer()?->full_name ?? __('Customer'), 'status' => mb_strtolower($status->label())]));
    }
}
