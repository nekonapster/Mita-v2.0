<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\EnsureAccountIsActive::class,
            \App\Http\Middleware\EnsureInstallationIsAvailable::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (
            \Symfony\Component\HttpFoundation\Response $response
        ) {
            if (
                $response->getStatusCode() === 419
                && request()->isMethod('POST')
                && request()->is('login')
                && ! request()->expectsJson()
            ) {
                return redirect()
                    ->route('login')
                    ->with(
                        'session_expired',
                        'Tu sesión ha caducado. Por favor, vuelve a iniciar sesión.'
                    );
            }

            return $response;
        });
    })->create();
