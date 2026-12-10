<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Middleware;

/**
 * The framework's protection against cross-site form posts, without its XSRF-TOKEN cookie.
 *
 * That cookie is readable by JavaScript (it has no HttpOnly flag) and exists only for scripts that
 * send their own requests. Every form here carries the token in a hidden field instead, so the
 * cookie would only be one more thing for a scanner to flag. Requests are still checked exactly
 * as before.
 */
class PreventRequestForgery extends Middleware
{
    /**
     * @var bool
     */
    protected $addHttpCookie = false;
}
