<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds security headers to every response.
 *
 * The Content Security Policy only allows scripts and styles from this site
 * (plus a per-request nonce). There are no inline scripts, no CDNs and no
 * third-party trackers, so the policy can stay strict. The only outside
 * source is pictures from the map tile server (the booking map).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::cspNonce() ?? Vite::useCspNonce();

        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // geolocation=(self): "Use my location" on the booking map; the phone still asks the person first.
            // No ad-interest (Topics) entry: the site runs no ad or tracking scripts that could read it, and browsers
            // without that feature (Edge) log every page that names it as an error.
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(self), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ];

        // The debug error page uses inline styles and scripts; never relax the policy in production.
        $isDebugErrorPage = config('app.debug') && $response->getStatusCode() >= 500;

        if (! $isDebugErrorPage) {
            $headers['Content-Security-Policy'] = $this->contentSecurityPolicy($nonce);
        }

        if (app()->isProduction()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            $response->headers->set($name, $value);
        }

        // Do not advertise the PHP version (PHP adds this header itself when expose_php=On).
        $response->headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }

    private function contentSecurityPolicy(string $nonce): string
    {
        $script = ["'self'", "'nonce-{$nonce}'"];
        $style = ["'self'"];
        $connect = ["'self'"];

        // While `npm run dev` is running, Vite serves assets from its own dev server.
        if (Vite::isRunningHot()) {
            $hot = rtrim((string) file_get_contents(public_path('hot')));
            $ws = preg_replace('#^http#', 'ws', $hot);
            $script[] = $hot;
            $style[] = $hot;
            $style[] = "'unsafe-inline'"; // dev only: Vite injects CSS through <style> tags
            $connect[] = $hot;
            $connect[] = $ws;
        }

        $directives = [
            "default-src 'self'",
            'script-src '.implode(' ', $script),
            'style-src '.implode(' ', $style),
            "img-src 'self' data: ".$this->mapTileOrigin(),
            "font-src 'self'",
            'connect-src '.implode(' ', $connect),
            "form-action 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "object-src 'none'",
            "manifest-src 'self'",
        ];

        if (app()->isProduction()) {
            $directives[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directives);
    }

    /** The one outside host allowed to send pictures: the map tiles of the booking map (config cooltek.map.tiles). */
    private function mapTileOrigin(): string
    {
        $url = parse_url((string) config('cooltek.map.tiles'));

        return 'https://'.($url['host'] ?? 'tile.openstreetmap.org');
    }
}
