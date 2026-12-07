<?php

use App\Http\Controllers\SeoController;
use App\Http\Middleware\EnsureSubscriptionIsActive;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveTenantContext;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetRequestLocale;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
            Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'super_admin' => EnsureSuperAdmin::class,
            'subscription.active' => EnsureSubscriptionIsActive::class,
            'tenant.context' => ResolveTenantContext::class,
        ]);

        $trustedProxies = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,::1'))
        )));
        $middleware->trustProxies(at: $trustedProxies);

        $middleware->encryptCookies(except: [
            'app_locale',
            'menu_locale_selected',
        ]);

        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: ResolveTenantContext::class,
        );

        $middleware->web(
            append: [
                SecurityHeaders::class,
                AuthenticateSession::class,
                ResolveTenantContext::class,
                SetRequestLocale::class,
                HandleInertiaRequests::class,
            ],
        );
        $middleware->api(
            prepend: [
                HandleCors::class,
                SecurityHeaders::class,
            ],
            append: [
                ResolveTenantContext::class,
            ],
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (PostTooLargeException $exception, Request $request) {
            $message = 'Os arquivos enviados excedem o limite máximo de 80MB por envio (máx. 20MB por story e 5MB por logo/capa).';

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                    'error_code' => 'PAYLOAD_TOO_LARGE',
                ], 413);
            }

            return redirect()->back()->with('error', $message);
        });

        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->expectsJson() && ! $request->is('api/*')) {
                return null;
            }

            if (config('app.debug')) {
                return null;
            }

            if ($exception instanceof ValidationException ||
                $exception instanceof AuthenticationException ||
                $exception instanceof AuthorizationException ||
                $exception instanceof ModelNotFoundException) {
                return null;
            }

            if ($exception instanceof ThrottleRequestsException) {
                return response()->json([
                    'success' => false,
                    'message' => 'Muitas tentativas em pouco tempo. Aguarde alguns instantes antes de tentar novamente.',
                    'error_code' => 'RATE_LIMIT_EXCEEDED',
                ], 429);
            }

            $statusCode = $exception instanceof HttpExceptionInterface
                ? $exception->getStatusCode()
                : 500;

            $statusCode = ($statusCode >= 400 && $statusCode <= 599) ? $statusCode : 500;

            Log::error('Unhandled API exception', [
                'message' => $exception->getMessage(),
                'exception' => get_class($exception),
                'trace' => $exception->getTraceAsString(),
                'path' => $request->path(),
                'method' => $request->method(),
            ]);

            return response()->json([
                'success' => false,
                'message' => __('common.error.unexpected'),
                'error_code' => 'UNEXPECTED_ERROR',
            ], $statusCode);
        });
    })->create();
