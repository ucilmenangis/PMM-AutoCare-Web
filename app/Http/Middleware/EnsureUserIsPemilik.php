<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laporan memuat angka keuangan (pendapatan, rasio non-tunai), jadi hanya
 * pemilik bengkel yang boleh membukanya; admin tetap memakai panel operasional.
 */
class EnsureUserIsPemilik
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->role !== User::ROLE_PEMILIK) {
            abort(403, 'Hanya pemilik bengkel yang boleh membuka laporan.');
        }

        return $next($request);
    }
}
