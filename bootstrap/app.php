
<?php

use App\Http\Responses\ApiResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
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
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {

        // Return JSON responses for API requests
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) =>
                $request->is('api/*') || $request->expectsJson(),
        );

        // Handle validation errors (HTTP 422)
        $exceptions->render(function (
            ValidationException $exception,
            Request $request
        ) {
            if (!$request->is('api/*')) {
                return null;
            }

            return ApiResponse::error(
                'Validation failed.',
                $exception->errors(),
                422
            );
        });

        // Handle HTTP errors such as 404 and 405
        $exceptions->render(function (
            HttpExceptionInterface $exception,
            Request $request
        ) {
            if (!$request->is('api/*')) {
                return null;
            }

            $statusCode = $exception->getStatusCode();

            $message = $statusCode === 404
                ? 'Resource not found.'
                : 'The request could not be completed.';

            return ApiResponse::error(
                $message,
                null,
                $statusCode
            );
        });

        // Hide unexpected internal errors from API clients
        $exceptions->render(function (
            Throwable $exception,
            Request $request
        ) {
            if (!$request->is('api/*')) {
                return null;
            }

            return ApiResponse::error(
                'An unexpected server error occurred.',
                null,
                500
            );
        });

    })->create();
