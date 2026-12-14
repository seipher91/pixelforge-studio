<?php

namespace App\Exceptions;

use Illuminate\Http\RedirectResponse;
use RuntimeException;

class PixelforgeUnavailableException extends RuntimeException
{
    /**
     * Send the user back to the form with a readable error instead of a 500 page.
     */
    public function render(): RedirectResponse
    {
        return back()->withErrors([
            'pixelforge' => __('Pixelforge is unreachable right now, so we could not price your image. Please try again in a moment.'),
        ]);
    }
}
