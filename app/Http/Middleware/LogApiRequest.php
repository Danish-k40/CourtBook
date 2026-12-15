<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Logs every API call with a request id, status and latency. */
class LogApiRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = $request->header('X-Request-Id') ?: (string) Str::uuid();
        Log::shareContext(['request_id' => $requestId]);
        $startedAt = microtime(true);

        $response = $next($request);

        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);
        $response->headers->set('X-Request-Id', $requestId);
        $response->headers->set('X-Response-Time', "{$durationMs}ms");

        Log::channel('api')->log($response->getStatusCode() >= 500 ? 'error' : 'info', 'api.request', [
            'method' => $request->method(),
            'path' => $request->path(),
            'status' => $response->getStatusCode(),
            'duration_ms' => $durationMs,
            'user_id' => $request->user()?->id,
        ]);

        return $response;
    }
}
