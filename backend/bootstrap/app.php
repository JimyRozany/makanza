<?php

use App\Http\Middleware\EnsureAdvertiserVerified;
use App\Http\Middleware\EnsureSeekerVerified;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RequestIdMiddleware;
use App\Http\Middleware\SetLocaleFromHeader;
use App\Support\ApiExceptionHandler;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api/v1.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequestIdMiddleware::class);
        $middleware->statefulApi();
        $middleware->api(append: [SetLocaleFromHeader::class]);

        // Access checks must run BEFORE route-model binding, otherwise a user without the right
        // role/permission (or a suspended one) would get a misleading 404 instead of 403.
        // The locale is set first so their errors (e.g. identity_unverified) follow Accept-Language.
        foreach ([SetLocaleFromHeader::class, EnsureUserIsActive::class, RoleMiddleware::class, PermissionMiddleware::class, RoleOrPermissionMiddleware::class, EnsureAdvertiserVerified::class, EnsureSeekerVerified::class] as $accessMiddleware) {
            $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: $accessMiddleware);
        }

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'advertiser.verified' => EnsureAdvertiserVerified::class,
            'seeker.verified' => EnsureSeekerVerified::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiExceptionHandler::render($e, $request);
            }
        });
    })->create();
