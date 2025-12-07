<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Register middleware for API routes only
        $middleware->api(append: [
            \App\Http\Middleware\LogApiRequests::class,
        ]);

        // Or register globally for all routes:
        // $middleware->append(\App\Http\Middleware\LogApiRequests::class);

        // Or register with alias:
        // $middleware->alias([
        //     'log.api' => \App\Http\Middleware\LogApiRequests::class,
        // ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
