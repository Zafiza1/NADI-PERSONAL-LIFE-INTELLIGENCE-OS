<?php

namespace App\Shared;

use Closure;
use Illuminate\Http\Request;

final class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $response->headers->add([
            'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'same-origin',
            'Cache-Control' => 'no-store, private', 'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
        ]);

        return $response;
    }
}
