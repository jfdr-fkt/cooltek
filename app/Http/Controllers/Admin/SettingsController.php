<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DayLevel;
use App\Http\Controllers\Controller;
use App\Models\DayStatus;
use App\Models\ServiceArea;
use App\Models\ServiceType;
use App\Models\Setting;
use App\Services\ActivityLogger;
use App\Support\BookingWindow;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** S13 Services, Towns and Booking Days: daily guides, service areas, the days customers can book, marked days. */
class SettingsController extends Controller
{
    public function index(): View
    {
        return view('admin.settings', [
            'services' => ServiceType::orderBy('service_type_id')->get(),
            'openWeekdays' => BookingWindow::openWeekdays(),
            'cutoffTime' => BookingWindow::cutoffTime(),
            'areas' => ServiceArea::orderByDesc('servicing_covered')->orderBy('area_name')->get(),
            'overrides' => DayStatus::with(['serviceType:service_type_id,type_name', 'setBy:user_id,full_name'])
                ->where('status_date', '>=', CarbonImmutable::today()->format('Y-m-d'))
                ->orderBy('status_date')
                ->limit(60)
                ->get(),
        ]);
    }

    public function updateService(Request $request, ServiceType $service): RedirectResponse
    {
        $data = $request->validate([
            'daily_guide' => ['nullable', 'integer', 'min:1', 'max:50'],
            'guide_unit' => ['required', Rule::in(['jobs', 'units'])],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'description' => ['nullable', 'string', 'max:160'],
        ]);

        $fields = ['daily_guide', 'guide_unit', 'status', 'description'];
        $old = $service->only($fields);
        $service->update($data);

        ActivityLogger::log('settings.service_updated', 'settings', $service->service_type_id, $old, $service->only($fields));

        return back()->with('status', __(':name saved.', ['name' => $service->type_name]));
    }

    /** The days of the week customers can book, and the cut-off for next-day requests. */
    public function updateBookingDays(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'open_days' => ['required', 'array', 'min:1'],
            'open_days.*' => ['integer', 'between:1,7', 'distinct'],
            'cutoff_time' => ['required', 'date_format:H:i'],
        ], [
            'open_days.required' => __('Tick at least one day customers can book.'),
            'open_days.min' => __('Tick at least one day customers can book.'),
        ]);

        $old = ['open_days' => BookingWindow::openWeekdays(), 'cutoff_time' => BookingWindow::cutoffTime()];
        $days = array_map('intval', $data['open_days']);
        sort($days);

        Setting::put(BookingWindow::OPEN_DAYS, implode(',', $days), $request->user());
        Setting::put(BookingWindow::CUTOFF, $data['cutoff_time'], $request->user());

        ActivityLogger::log('settings.booking_days_updated', 'settings', null, $old, ['open_days' => $days, 'cutoff_time' => $data['cutoff_time']]);

        return back()->with('status', __('Booking days saved. Customers can book :days.', ['days' => BookingWindow::openDaysLabel()]));
    }

    public function storeArea(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'area_name' => ['required', 'string', 'max:60', 'regex:/^[\pL\pM0-9 .,()\-]+$/u', Rule::unique('service_areas', 'area_name')],
            'servicing_covered' => ['sometimes', 'boolean'],
        ]);

        $area = ServiceArea::create([
            'area_name' => $data['area_name'],
            'servicing_covered' => $request->boolean('servicing_covered'),
            'status' => 'active',
        ]);

        ActivityLogger::log('settings.area_added', 'settings', $area->area_id, null, $area->only(['area_name', 'servicing_covered']));

        return back()->with('status', __(':name added.', ['name' => $area->area_name]));
    }

    public function updateArea(Request $request, ServiceArea $area): RedirectResponse
    {
        $data = $request->validate([
            'servicing_covered' => ['sometimes', 'boolean'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $old = $area->only(['servicing_covered', 'status']);
        $area->update(['servicing_covered' => $request->boolean('servicing_covered'), 'status' => $data['status']]);

        ActivityLogger::log('settings.area_updated', 'settings', $area->area_id, $old, $area->only(['servicing_covered', 'status']));

        return back()->with('status', __(':name saved.', ['name' => $area->area_name]));
    }

    public function storeDayStatus(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'status_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.now()->addYear()->format('Y-m-d')],
            'service_type_id' => ['nullable', 'integer', Rule::exists('service_types', 'service_type_id')],
            'status' => ['required', Rule::enum(DayLevel::class)->only([DayLevel::Open, DayLevel::Closed])],
            'note' => ['nullable', 'string', 'max:120'],
        ]);

        $dayStatus = DayStatus::updateOrCreate(
            ['status_date' => $data['status_date'], 'service_type_id' => $data['service_type_id'] ?? null],
            ['status' => $data['status'], 'note' => $data['note'] ?? null, 'set_by' => $request->user()->user_id],
        );

        ActivityLogger::log('settings.day_marked', 'settings', $dayStatus->day_status_id, null, $dayStatus->only(['status_date', 'service_type_id', 'status', 'note']));

        $label = DayLevel::from($data['status'])->markLabel();

        return back()->with('status', __(':day marked :level.', ['day' => CarbonImmutable::parse($data['status_date'])->translatedFormat('D, M j'), 'level' => $label]));
    }

    public function destroyDayStatus(DayStatus $dayStatus): RedirectResponse
    {
        $old = $dayStatus->only(['status_date', 'service_type_id', 'status', 'note']);
        $dayStatus->delete();

        ActivityLogger::log('settings.day_unmarked', 'settings', $dayStatus->day_status_id, $old, null);

        return back()->with('status', __('Mark removed. The day follows the open days and the daily guides again.'));
    }
}
