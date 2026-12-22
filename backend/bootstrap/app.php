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
        // ASTM hashes and non-numeric result strings must retain their exact bytes.
        $middleware->trimStrings(except: [
            fn (\Illuminate\Http\Request $request) => $request->is('api/device/manual-results', 'api/device/bridge/results', 'api/device/fa50/batch', 'api/device/bc230/preview', 'api/device/bc230/batch', 'api/lab-basket/preview', 'api/lab-basket/send')
                || ($request->is('api/device/results') && \App\Services\GenruiFa50::isFrame($request)),
        ]);
        $middleware->convertEmptyStringsToNull(except: [
            fn (\Illuminate\Http\Request $request) => $request->is('api/device/manual-results', 'api/device/bridge/results', 'api/device/fa50/batch', 'api/device/bc230/preview', 'api/device/bc230/batch', 'api/lab-basket/preview', 'api/lab-basket/send')
                || ($request->is('api/device/results') && \App\Services\GenruiFa50::isFrame($request)),
        ]);
        $middleware->append([
            \App\Demo\DemoGuard::class,
            \App\Http\Middleware\SecurityHeaders::class,
            \App\Http\Middleware\CorsMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
