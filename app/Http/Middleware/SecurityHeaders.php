<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Tells browsers to be careful: no other website may show our pages in a frame, and files are only what they say they are. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $set = ['X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'SAMEORIGIN', 'Referrer-Policy' => 'strict-origin-when-cross-origin', 'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()'];
        if ($request->isSecure()) {
            $set['Strict-Transport-Security'] = 'max-age=31536000';
        }
        foreach ($set as $name => $value) {
            $response->headers->has($name) || $response->headers->set($name, $value);
        }
        // Pages of the dashboard are not kept by the browser, so they cannot be opened after signing out
        if ($request->is('admin', 'admin/*') && str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }
        headers_sent() || header_remove('X-Powered-By');

        return $response;
    }
}
