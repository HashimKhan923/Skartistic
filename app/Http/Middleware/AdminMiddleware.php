<?php

namespace App\Http\Middleware;

use App\Support\Access;
use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Every admin request passes here: signed in, account still active, and allowed to do this. */
class AdminMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $user = Auth::user()) {
            return $this->toLogin($request, 'Please login to access the admin panel.');
        }

        if (! $user->isActive()) {
            Audit::record('access_ended', $user);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $this->toLogin($request, 'Access denied. This account has no active access to the admin panel.');
        }

        if ($user->must_change_password && ! $request->routeIs('admin.password.*', 'admin.logout')) {
            return $request->expectsJson() ? response()->json(['message' => 'Choose a new password first.'], 403) : redirect()->route('admin.password.change');
        }

        if (! $user->isSuper()) {
            $needed = Access::needed($request);
            foreach ($needed ?? ['super'] as $ability) {
                if ($needed === null || ! $user->allowed($ability)) {
                    Audit::record('denied', null, $request->method().' '.$request->path());
                    abort(403);
                }
            }
        }

        // Private pages must not stay in a shared computer's browser history after signing out
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function toLogin(Request $request, string $message): Response
    {
        return $request->expectsJson() ? response()->json(['message' => $message], 401) : redirect()->route('admin.login')->with('error', $message);
    }
}
