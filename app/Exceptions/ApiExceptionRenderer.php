<?php

namespace App\Exceptions;

use App\Exceptions\Booking\BookingException;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/** Converts any exception raised under /api/* into the standard error envelope. */
final class ApiExceptionRenderer
{
    public static function render(Throwable $e): JsonResponse
    {
        return match (true) {
            $e instanceof BookingException => ApiResponse::error($e->getMessage(), $e->status(), $e->errorCode(), $e->errors),
            $e instanceof ValidationException => ApiResponse::error('The given data was invalid.', 422, 'VALIDATION_ERROR', $e->errors()),
            $e instanceof AuthenticationException => ApiResponse::error('Unauthenticated. Provide a valid Bearer token.', 401, 'UNAUTHENTICATED'),
            $e instanceof AccessDeniedHttpException => ApiResponse::error($e->getMessage() ?: 'This action is unauthorized.', 403, 'FORBIDDEN'),
            $e instanceof NotFoundHttpException => ApiResponse::error('Resource not found.', 404, 'NOT_FOUND'),
            $e instanceof ThrottleRequestsException => ApiResponse::error('Too many requests. Please slow down.', 429, 'TOO_MANY_REQUESTS'),
            $e instanceof HttpExceptionInterface => ApiResponse::error($e->getMessage() ?: 'Request failed.', $e->getStatusCode(), 'HTTP_ERROR'),
            default => ApiResponse::error(
                config('app.debug') ? $e->getMessage() : 'Something went wrong. Please try again later.',
                500,
                'SERVER_ERROR',
            ),
        };
    }
}
