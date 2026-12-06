<?php

use App\Exceptions\DeviceApiException;
use App\Http\Middleware\RequireRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => RequireRole::class]);

        $middleware->redirectUsersTo(fn (Request $request): string => route($request->user()->landingRoute()));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->report(function (Throwable $exception): ?bool {
            if (! request()->is('api/v1/device', 'api/v1/device/*')) {
                return null;
            }

            Log::error('Device API request failed.', ['exception_class' => $exception::class]);

            return false;
        });
        $exceptions->render(function (Throwable $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/v1/device', 'api/v1/device/*')) {
                return null;
            }
            if ($exception instanceof ValidationException) {
                return DeviceApiException::response(422, 'invalid_request', 'Check the device request fields.', fields: $exception->errors());
            }

            return match (true) {
                $exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500 => DeviceApiException::response(
                    $exception->getStatusCode(), 'unsupported_operation', 'This device operation is unavailable.', $exception->getHeaders(),
                ),
                default => DeviceApiException::response(500, 'device_api_error', 'The device request could not be processed.'),
            };
        });
    })->create();
