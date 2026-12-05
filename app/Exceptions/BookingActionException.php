<?php

namespace App\Exceptions;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Thrown when a booking action is not allowed (for example, confirming a booking
 * that was already cancelled). The user is sent back with a readable message
 * instead of an error page.
 */
class BookingActionException extends RuntimeException
{
    public function render(Request $request): RedirectResponse
    {
        return back()->withInput()->with('error', $this->getMessage());
    }
}
