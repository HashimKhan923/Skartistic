<?php

// ══════════════════════════════════════════════════
// bootstrap/app.php  (Laravel 11)
// ══════════════════════════════════════════════════

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {

        // Register 'admin' as a named route middleware alias
        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
        ]);

        // Applies to every web request: resolves the active locale and
        // records page-view analytics (used by the admin Analytics dashboard).
        $middleware->web(append: [
            \App\Http\Middleware\SecurityHeaders::class,
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\TrackPageView::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Business rules ("only PKR 500 is still open") are shown to the person, not logged as faults
        $exceptions->dontReport(\DomainException::class);
        $exceptions->render(function (\DomainException $e, \Illuminate\Http\Request $request) {
            if ($request->is('admin/*')) {
                return $request->expectsJson() ? response()->json(['message' => $e->getMessage(), 'errors' => ['rule' => [$e->getMessage()]]], 422) : back()->withInput()->with('error', $e->getMessage());
            }
        });
    })->create();