<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PasswordVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Autentikasi panel website (admin & pemilik).
 *
 * Pelanggan tidak boleh masuk lewat sini — mereka memakai aplikasi mobile
 * melalui POST /api/v1/auth/login (konsep_pemrograman.md § 1).
 */
class LoginController extends Controller
{
    private const MAKS_PERCOBAAN = 5;

    private const JEDA_DETIK = 60;

    public function showLoginForm(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $kredensial = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ], [], [
            'email' => 'email',
            'password' => 'password',
        ]);

        // Batasi tebakan password: dihitung per email + IP agar satu
        // penyerang tidak bisa mencoba terus, tanpa mengunci pengguna lain.
        $kunciPercobaan = Str::lower($kredensial['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($kunciPercobaan, self::MAKS_PERCOBAAN)) {
            $detik = RateLimiter::availableIn($kunciPercobaan);

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => "Terlalu banyak percobaan login. Coba lagi dalam {$detik} detik."]);
        }

        RateLimiter::hit($kunciPercobaan, self::JEDA_DETIK);

        $user = User::where('email', $kredensial['email'])->first();

        // Tolak lebih awal bila akun tidak ada atau bukan admin/pemilik.
        if ($user === null || ! in_array($user->role, [User::ROLE_ADMIN, User::ROLE_PEMILIK], true)) {
            // Pelanggan hanya dilayani lewat aplikasi mobile.
            $pesan = $user !== null && $user->role === User::ROLE_PELANGGAN
                ? 'Akun pelanggan hanya dapat mengakses aplikasi mobile.'
                : 'Email atau password salah.';

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => $pesan]);
        }

        $remember = $request->boolean('remember');
        $algorithm = Hash::info($user->password)['algoName'] ?? null;

        if ($algorithm === 'bcrypt' && Hash::getDefaultDriver() === 'bcrypt') {
            $authenticated = Auth::attempt([
                'email' => $kredensial['email'],
                'password' => $kredensial['password'],
            ], $remember);
        } else {
            $authenticated = in_array($algorithm, ['bcrypt', 'argon2id', 'argon2i'], true)
                && PasswordVerifier::check($kredensial['password'], $user->password);
            if ($authenticated) {
                Auth::login($user, $remember);
            }
        }

        if (! $authenticated) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Email atau password salah.']);
        }

        RateLimiter::clear($kunciPercobaan);
        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('auth.login')->with('sukses', 'Anda telah keluar dari panel admin.');
    }
}
