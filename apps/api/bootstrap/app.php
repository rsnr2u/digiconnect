<?php

use App\Http\Middleware\AssignRequestId;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Lets the Next.js SPA authenticate via first-party cookies against
        // Sanctum's stateful domains (config/sanctum.php) instead of every
        // client needing to juggle bearer tokens (spec §24/§35).
        $middleware->statefulApi();

        // spec §37 "Observability": correlates every log line for one
        // request under a single request_id. Appended (not prepended) so
        // it runs after statefulApi()'s own session/auth resolution --
        // $request->user() needs to already be resolvable at this point,
        // confirmed in AssignRequestIdTest.
        $middleware->api(append: [AssignRequestId::class]);

        // Baseline API rate limiting (spec §35). Per-plan limits (spec §38/
        // §39) replace/extend this once billing exists.
        $middleware->throttleApi();

        // Enables Auth::guard('web')->logoutOtherDevices() (spec §5
        // "Session management") -- without this, that call silently does
        // nothing, since there's no per-session password marker to check
        // other sessions against.
        $middleware->authenticateSessions();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // spec §3/§44 reserves the SENTRY config category (Phase 1); no
        // real DSN exists in this dev environment (same disclosed gap as
        // Stripe/OpenAI/Anthropic) -- Sentry's own SDK safely no-ops
        // reporting when `SENTRY_LARAVEL_DSN` is unset, rather than this
        // app needing its own conditional. Real error tracking starts
        // working the moment a real DSN is configured, no code change
        // needed. See docs/deployment.md.
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Every exception on an API request renders through the standard
        // envelope (spec §34) instead of Laravel's default HTML/JSON error
        // pages, so frontend clients only ever handle one error shape.
        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            return ApiResponse::error(
                'VALIDATION_ERROR',
                'The given data was invalid.',
                $e->errors(),
                $e->status,
            );
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            return ApiResponse::error('UNAUTHENTICATED', $e->getMessage(), status: 401);
        });

        // NOTE: Laravel's own Handler::prepareException() converts both
        // AuthorizationException -> AccessDeniedHttpException and
        // ModelNotFoundException -> NotFoundHttpException *before* any
        // render() closures run (see vendor/laravel/framework/.../
        // Exceptions/Handler.php). A closure type-hinted on either of
        // those original exception classes is dead code -- it was written
        // that way here first and never actually fired; found via a real
        // 403 test during Phase 2, not by reading the framework source
        // first. Handle the classes Laravel actually hands to render().
        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            return ApiResponse::error('FORBIDDEN', $e->getMessage() ?: 'This action is unauthorized.', status: 403);
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            return ApiResponse::error('NOT_FOUND', 'The requested resource was not found.', status: 404);
        });

        $exceptions->render(function (TooManyRequestsHttpException $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            return ApiResponse::error('TOO_MANY_REQUESTS', 'Too many requests.', status: 429);
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            return ApiResponse::error(
                'HTTP_ERROR',
                $e->getMessage() ?: 'An error occurred.',
                status: $e->getStatusCode(),
            );
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            $debug = config('app.debug');

            return ApiResponse::error(
                'SERVER_ERROR',
                $debug ? $e->getMessage() : 'An unexpected error occurred.',
                $debug ? ['exception' => get_class($e), 'file' => $e->getFile(), 'line' => $e->getLine()] : null,
                500,
            );
        });
    })->create();
