<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\ServiceArea;
use Illuminate\View\View;

/** Legal pages: privacy, terms, refunds and cancellations, cookies. */
class PageController extends Controller
{
    public function privacy(): View
    {
        return view('public.legal.privacy');
    }

    public function terms(): View
    {
        return view('public.legal.terms', [
            'servicingTowns' => ServiceArea::active()->where('servicing_covered', true)->orderBy('area_name')->pluck('area_name'),
        ]);
    }

    public function refunds(): View
    {
        return view('public.legal.refunds');
    }

    public function cookies(): View
    {
        return view('public.legal.cookies', [
            'sessionCookie' => config('session.cookie'),
            'lifetime' => (int) config('session.lifetime'),
        ]);
    }
}
