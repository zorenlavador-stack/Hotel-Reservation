<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class ApiIdempotent
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header('Idempotency-Key');

        if ($key === '' || strlen($key) > 64) {
            return response()->json([
                'success' => false,
                'message' => 'The Idempotency-Key header is required.',
                'errors'  => null,
            ], 422);
        }

        $cacheKey = 'idem:' . $request->user()->id . ':' . $key;

        // Cache::add() stores the key only if it is new. The first request wins.
        if (! Cache::add($cacheKey, true, now()->addHours(2))) {
            return response()->json([
                'success' => false,
                'message' => 'Duplicate request ignored.',
                'errors'  => null,
            ], 409);
        }

        $response = $next($request);

        // If the request failed, free the key so the user can correct it and retry
        if ($response->getStatusCode() >= 400) {
            Cache::forget($cacheKey);
        }

        return $response;
    }
}