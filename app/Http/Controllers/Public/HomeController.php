<?php

namespace App\Http\Controllers\Public;

use App\Enums\MediaPlacement;
use App\Http\Controllers\Controller;
use App\Models\MediaItem;
use App\Models\ServiceArea;
use App\Models\ServiceType;
use Illuminate\View\View;

/** Public home page: what the shop does, photos and videos of its work, and the way to book. */
class HomeController extends Controller
{
    public function __invoke(): View
    {
        // Three small queries: services (with their photo), visible media, towns.
        $services = ServiceType::active()->with('photo')->orderBy('service_type_id')->get();
        $media = MediaItem::query()->visible()->whereIn('placement', [MediaPlacement::Hero, MediaPlacement::Gallery])
            ->orderBy('sort_order')->orderBy('media_id')->get();

        return view('public.home', [
            'services' => $services,
            'hero' => $media->firstWhere('placement', MediaPlacement::Hero),
            'gallery' => $media->where('placement', MediaPlacement::Gallery)->values(),
            'towns' => ServiceArea::active()->where('servicing_covered', true)->orderBy('area_name')->pluck('area_name'),
        ]);
    }
}
