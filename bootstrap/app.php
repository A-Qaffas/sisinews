<?php

use App\Http\Middleware\CachePublicPages;
use App\Http\Middleware\CountSiteTraffic;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['locale' => SetLocale::class, 'traffic' => CountSiteTraffic::class, 'page-cache' => CachePublicPages::class]);
        // Global (not the web group) so URLs that match no route, such as scanner 404s, carry the headers too.
        // The middleware itself skips /admin, /livewire* and /filament/*, whose UI needs inline scripts.
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
