<?php

namespace App\Http\Controllers\Public;

use App\Enums\DayLevel;
use App\Enums\MediaPlacement;
use App\Http\Controllers\Controller;
use App\Models\MediaItem;
use App\Models\ServiceArea;
use App\Models\ServiceType;
use App\Services\AvailabilityService;
use App\Support\BookingWindow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Public home page: what the shop does, photos and videos of its work, and the way to book. */
class HomeController extends Controller
{
    public function __invoke(AvailabilityService $availability): View
    {
        // Small queries: services (with their photo), visible media, towns, and the bookings of the next two weeks.
        $services = ServiceType::active()->with('photo')->orderBy('service_type_id')->get();
        $media = MediaItem::query()->visible()->whereIn('placement', [MediaPlacement::Hero, MediaPlacement::Gallery])
            ->orderBy('sort_order')->orderBy('media_id')->get();

        return view('public.home', [
            'services' => $services,
            'hero' => $media->firstWhere('placement', MediaPlacement::Hero),
            'gallery' => $media->where('placement', MediaPlacement::Gallery)->values(),
            'towns' => ServiceArea::active()->where('servicing_covered', true)->orderBy('area_name')->pluck('area_name'),
            'nextOpenDay' => $this->nextOpenDay($availability, $services),
        ]);
    }

    /**
     * The first day a request for the first service (cleaning) can still get a slot, from the same
     * busy levels as the booking page: shown on the home page as "Next open day".
     */
    private function nextOpenDay(AvailabilityService $availability, Collection $services): ?CarbonImmutable
    {
        $first = $services->first();

        if ($first === null) {
            return null;
        }

        $days = $availability->range(BookingWindow::firstDay(), BookingWindow::lastDay(), collect([$first]))[$first->service_type_id] ?? [];

        foreach ($days as $date => $info) {
            if (in_array($info['level'], [DayLevel::Open, DayLevel::Busy], true)) {
                return CarbonImmutable::parse($date);
            }
        }

        return null;
    }
}
