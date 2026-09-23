<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserCanViewReports
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! in_array($user->role, [User::ROLE_ADMIN, User::ROLE_PEMILIK], true)) {
            throw new AuthorizationException('Akun ini tidak berhak mengakses laporan.');
        }

        return $next($request);
    }
}
