<?php

use App\Game\Guild\GuildConflict;
use App\Http\Middleware\ApiHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(ApiHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(GuildConflict::class);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            if ($exception instanceof ValidationException) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'code' => 'validation_failed',
                    'errors' => $exception->errors(),
                ], 422);
            }

            if ($exception instanceof GuildConflict) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'code' => $exception->reason,
                ], 409);
            }

            if ($exception instanceof AuthenticationException) {
                return response()->json(['message' => 'Sign in to continue.', 'code' => 'unauthenticated'], 401);
            }

            $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
            $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
            $code = match ($status) {
                404 => 'not_found',
                419 => 'invalid_csrf',
                429 => 'rate_limited',
                default => $status >= 500 ? 'server_error' : 'request_failed',
            };

            return response()->json([
                'message' => Response::$statusTexts[$status] ?? ($status === 419 ? 'Session expired.' : 'Request failed.'),
                'code' => $code,
            ], $status, $headers);
        });
    })->create();
