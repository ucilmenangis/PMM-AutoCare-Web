<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Batasi endpoint API berdasarkan role pengguna.
 *
 * Dipakai pada endpoint operasional yang bukan milik pelanggan — misalnya
 * penetapan deadline servis (PRD fitur deadline § 7.3), yang hanya boleh
 * diakses admin.
 *
 * Pemakaian di route:
 *
 *     ->middleware('api.role:admin')
 *     ->middleware('api.role:admin,pemilik')
 *
 * Role diambil dari auth context, BUKAN dari request, sehingga tidak bisa
 * dipalsukan lewat body/query.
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
