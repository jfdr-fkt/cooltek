<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceType;
use App\Support\FlyerQr;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Flyer QR code: a code for printed flyers that opens the site, to promote the shop and its services. */
class FlyerController extends Controller
{
    public function show(): View
    {
        return view('admin.flyer', [
            'url' => FlyerQr::url(),
            'qr' => FlyerQr::inlineSvg(__('QR code that opens :url', ['url' => FlyerQr::url()])),
            'services' => ServiceType::active()->orderBy('service_type_id')->pluck('type_name'),
        ]);
    }

    /** The code as a file: svg for print shops, png for phones and chats. */
    public function download(string $format): Response
    {
        [$body, $type] = match ($format) {
            'svg' => [FlyerQr::svg(), 'image/svg+xml'],
            'png' => [FlyerQr::png(), 'image/png'],
        };

        return response($body, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="booking-qr-code.'.$format.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
