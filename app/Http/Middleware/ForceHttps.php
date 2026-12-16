<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In production every plain HTTP request is redirected to HTTPS, except the /up health
 * check, which the host calls over its internal network (it returns no data).
 *
 * The target is always a page of this site: an address that starts with two slashes
 * (//other.example/) would otherwise be taken as another site's address and sent there.
 */
class ForceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isProduction() && ! $request->isSecure() && ! $request->is('up')) {
            return redirect()->secure('/'.ltrim($request->getRequestUri(), '/'), 301);
        }

        return $next($request);
    }
}
