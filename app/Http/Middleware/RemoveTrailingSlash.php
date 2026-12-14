<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An address typed or shared with a slash at the end (/book/) moves to the same address without
 * it (/book). The web server used to do this itself, but behind the hosting proxy it only sees
 * plain HTTP on its own inner port, so it sent visitors to an address that does not open.
 */
class RemoveTrailingSlash
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->getPathInfo();

        if ($path === '/' || ! str_ends_with($path, '/') || ! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        // Always a path of this site: trimming every slash keeps "//other.example/" from becoming
        // a link to another site.
        $target = url('/'.trim($path, '/'));
        $query = $request->getQueryString();

        return redirect()->to($query === null ? $target : $target.'?'.$query, 301);
    }
}
