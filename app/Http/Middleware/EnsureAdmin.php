<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin()) {
            // Suspicious activity: a non-admin tried an admin endpoint
            Log::channel('security')->warning('Blocked non-admin access to an admin endpoint', [
                'user_id' => $user?->id,
                'email'   => $user?->email,
                'ip'      => $request->ip(),
                'method'  => $request->method(),
                'path'    => $request->path(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to do this.',
                'errors'  => null,
            ], 403);
        }

        return $next($request);
    }
}