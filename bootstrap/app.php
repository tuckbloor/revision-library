<?php

use App\Http\Controllers\DocumentDavController;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\UseGatewayAssets;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::match(['GET', 'HEAD', 'OPTIONS', 'PROPFIND', 'PUT', 'LOCK', 'UNLOCK'], '/dav/edit/{ticket}/{path?}', fn (Request $request, DocumentDavController $controller) => app()->call($controller, ['request' => $request]))
                ->where(['ticket' => '[a-f0-9]{64}', 'path' => '.*']);
            Route::match(['GET', 'HEAD', 'OPTIONS', 'PROPFIND', 'PROPPATCH', 'PUT', 'LOCK', 'UNLOCK', 'DELETE', 'COPY', 'MOVE'], '/dav/{path?}', fn (Request $request, DocumentDavController $controller) => app()->call($controller, ['request' => $request]))
                ->where('path', '.*');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: ['127.0.0.1'], headers: Request::HEADER_X_FORWARDED_PROTO);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(prepend: [UseGatewayAssets::class], append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
