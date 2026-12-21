<?php

use App\Enums\SecurityLogEvent;
use App\Exceptions\ApiMessageException;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Http\Middleware\EnsureCustomerAccountIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use App\Services\SecurityLog\SecurityLogService;
use App\Support\AdminHome;
use App\Support\ApiAuthErrorResponse;
use App\Support\ApiFrameworkErrorResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SetLocale::class, HandleInertiaRequests::class]);
        $middleware->statefulApi();

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'admin.active' => EnsureAdminIsActive::class,
            'customer.active' => EnsureCustomerAccountIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        $exceptions->render(function (ApiMessageException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiAuthErrorResponse::fromMessageException($exception);
        });

        $exceptions->render(function (ValidationException $exception, Request $request) {
            return ApiAuthErrorResponse::fromValidation($exception, $request);
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! ApiAuthErrorResponse::shouldHandleAuthentication($request, $exception)) {
                return null;
            }

            return ApiAuthErrorResponse::fromAuthentication();
        });

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            $statusCode = $response->getStatusCode();

            $isStorageUrl = $request->is('storage/*') || str_contains($request->path(), 'storage/');

            if (in_array($statusCode, [401, 403], true) && ! $isStorageUrl) {
                app(SecurityLogService::class)->record(
                    event: SecurityLogEvent::UnauthorizedAccess,
                    actor: $request->user(),
                    metadata: [
                        'reason' => $statusCode === 401 ? 'Unauthenticated access attempt' : 'Forbidden action',
                        'url' => $request->fullUrl(),
                        'method' => $request->method(),
                        'status_code' => $statusCode,
                    ],
                    request: $request,
                );
            }

            if ($response->getStatusCode() === 429 && $request->header('X-Inertia')) {
                $retryAfter = (int) $response->headers->get('Retry-After', 60);

                if ($request->routeIs('top-up-cards.store')) {
                    return back()->with('error', 'top_up_cards.generation_throttled');
                }

                return back()->withErrors([
                    Fortify::username() => __('auth.throttle', ['seconds' => $retryAfter]),
                ]);
            }

            $isForbidden =
                $response->getStatusCode() === 403 ||
                $exception instanceof AuthorizationException ||
                ($exception instanceof HttpException && $exception->getStatusCode() === 403);

            if ($isForbidden && $request->user() && ! $request->is('api/*') && ! $request->expectsJson()) {
                $home = AdminHome::path($request->user());

                if ($home !== '/login' && $request->path() !== ltrim($home, '/')) {
                    return redirect()->to($home);
                }
            }

            if ($response->getStatusCode() === 404 && ! $request->is('api/*') && ! $request->expectsJson()) {
                Inertia::share(app(HandleInertiaRequests::class)->share($request));

                return Inertia::render('Errors/NotFound')->toResponse($request)->setStatusCode(404);
            }

            return ApiFrameworkErrorResponse::decorate($response, $exception, $request) ?? $response;
        });
    })
    ->create();
