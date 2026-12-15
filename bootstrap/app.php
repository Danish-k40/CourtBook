<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Exceptions\Booking\BookingException;
use App\Http\Middleware\LogApiRequest;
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
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [LogApiRequest::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Expected business outcomes (409/422) are logged by BookingService, not as errors.
        $exceptions->dontReport(BookingException::class);

        $exceptions->render(fn (Throwable $e, Request $request) => $request->is('api/*')
            ? ApiExceptionRenderer::render($e)
            : null);
    })->create();
