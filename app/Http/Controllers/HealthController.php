<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Health check for the host (Render calls /up to see whether the site is alive). It answers a
 * plain "OK" once the database responds, instead of the framework's stock page, which names the
 * framework and loads outside scripts. It runs without sessions, so pings create no session rows.
 */
class HealthController extends Controller
{
    public function __invoke(): Response
    {
        DB::select('select 1');

        return response('OK', 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
