<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Registers `throttle:api` on the framework's built-in `api`
        // middleware group, which ->withRouting()'s `api:` entry above
        // applies to every route in routes/api.php. The 'api' limiter itself
        // is defined in App\Providers\AppServiceProvider::boot().
        $middleware->throttleApi();
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Always render JSON (never Laravel's HTML error pages) for API requests.
        $exceptions->shouldRenderJsonWhen(function (Request $request, Throwable $e) {
            return $request->is('api/*') || $request->expectsJson();
        });

        // ValidationException is left untouched: Laravel's default JSON
        // render already returns 422 {"message": ..., "errors": {...}}.
        //
        // Illuminate\Database\Eloquent\ModelNotFoundException and
        // Illuminate\Auth\Access\AuthorizationException are not handled here
        // directly: Laravel's exception pipeline converts them (before any
        // render() callback for those specific classes would run) into
        // Symfony's NotFoundHttpException (404) and AccessDeniedHttpException
        // (403) respectively, both of which are HttpExceptionInterface and
        // therefore handled by the generic callback below.

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            // Covers NotFoundHttpException (404, including converted
            // ModelNotFoundException), AccessDeniedHttpException (403,
            // converted AuthorizationException), MethodNotAllowedHttpException,
            // and any other Symfony HTTP exception: keep its real status code
            // instead of collapsing everything to a generic 500. The message
            // is normalized for 404s so a converted ModelNotFoundException
            // never leaks internal model/class details to the client.
            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();

                return response()->json([
                    'message' => $status === 404
                        ? 'Not found.'
                        : ($e->getMessage() ?: 'Error.'),
                ], $status);
            }

            if (config('app.debug')) {
                // Don't swallow useful debug info during development; let
                // Laravel's normal (verbose) exception rendering take over.
                return null;
            }

            return response()->json(['message' => 'Server error.'], 500);
        });
    })->create();
