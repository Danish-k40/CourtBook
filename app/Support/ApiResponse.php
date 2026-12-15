<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/** The single place that defines the JSON envelope of every API response. */
final class ApiResponse
{
    public static function success(mixed $data = null, string $message = 'OK', int $status = 200, array $extra = []): JsonResponse
    {
        // A resource response keeps Laravel's pagination "links" and "meta" keys.
        $payload = $data instanceof JsonResource ? $data->response()->getData(true) : ['data' => $data];

        return response()->json(['success' => true, 'message' => $message] + $payload + $extra, $status);
    }

    public static function error(string $message, int $status, string $errorCode, array $errors = []): JsonResponse
    {
        $body = ['success' => false, 'message' => $message, 'error_code' => $errorCode];

        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return response()->json($body, $status);
    }
}
