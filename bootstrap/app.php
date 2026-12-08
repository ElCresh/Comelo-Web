<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\HideAdminPanel;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetWebLocale;
use App\Http\Middleware\TrustProxies;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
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
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->replace(Illuminate\Http\Middleware\TrustProxies::class, TrustProxies::class);
        $middleware->api(prepend: [SetLocale::class]);
        $middleware->web(append: [SetWebLocale::class]);
        // Laravel sorts the authentication middleware ahead of the others: the 404 for non-admins has to come first.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: HideAdminPanel::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->render(new ApiExceptionRenderer);
    })->create();
