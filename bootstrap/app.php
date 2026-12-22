<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['active' => \App\Http\Middleware\EnsureUserIsActive::class]);
        // First, so that every refusal after it is already in the client's language.
        $middleware->api(prepend: [\App\Http\Middleware\SetLocale::class]);
        // API only: there is no login page to redirect guests to, so they get a 401 instead
        // (Laravel's default redirect calls route('login') and fails with a 500).
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Expected answers to the client, not faults: keep them out of the error log.
        $exceptions->dontReport([\App\Exceptions\ConflictException::class, \App\Exceptions\InsufficientStockException::class]);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
