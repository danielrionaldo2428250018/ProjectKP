<?php

namespace App\Http\Middleware;

use Closure;

class SecurityHeaders
{
    public function handle($request, Closure $next)
    {
        $response = $next($request);
        $origin = filter_var(config('hadir.TURNSTILE_ENABLED'), FILTER_VALIDATE_BOOLEAN) ? ' https://challenges.cloudflare.com' : '';
        $response->headers->set('Content-Security-Policy', "default-src 'self'; script-src 'self'$origin; frame-src 'self'$origin; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'$origin; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
        foreach (['X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'same-origin', 'X-Frame-Options' => 'DENY', 'Permissions-Policy' => 'camera=(self), geolocation=(self), microphone=()', 'Cache-Control' => 'private, no-store'] as $k => $v) {
            $response->headers->set($k, $v);
        }
        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
