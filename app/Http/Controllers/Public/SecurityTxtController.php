<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;

/**
 * /.well-known/security.txt (RFC 9116): where to report a security problem. Security tools look
 * for this file first. It lists the shop's own contacts and always expires a year from today, so
 * it never goes stale.
 */
class SecurityTxtController extends Controller
{
    public function __invoke(): Response
    {
        $site = rtrim((string) config('app.url'), '/');
        $email = config('cooltek.business.email');
        $phone = preg_replace('/\D/', '', (string) config('cooltek.business.phone'));

        $contacts = array_filter([
            is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$email : null,
            // Philippine numbers as written locally (09...) become +63 9...
            $phone !== '' ? 'tel:+'.(str_starts_with($phone, '0') ? '63'.substr($phone, 1) : $phone) : null,
        ]) ?: [$site.route('data-requests.create', absolute: false)];

        $lines = [
            '# Found a security problem on this site? Please tell the shop privately first.',
            ...array_map(fn (string $contact): string => 'Contact: '.$contact, $contacts),
            'Expires: '.CarbonImmutable::today('UTC')->addYear()->format('Y-m-d\TH:i:s\Z'),
            'Preferred-Languages: en, fil',
            'Canonical: '.$site.'/.well-known/security.txt',
        ];

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
