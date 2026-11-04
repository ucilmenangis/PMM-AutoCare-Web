<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Batasi endpoint API berdasarkan role dari auth context (bukan request),
 * misalnya `->middleware('api.role:admin')`.
 */
class EnsureApiRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
                'data' => ['kode' => 'UNAUTHENTICATED'],
            ], 401);
        }

        if (! in_array($user->role, $roles, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Role akun ini tidak berhak mengakses endpoint tersebut.',
                'data' => ['kode' => 'FORBIDDEN'],
            ], 403);
        }

        return $next($request);
    }
}
