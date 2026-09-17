<?php

use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rute Website — Panel Admin & Pemilik Bengkel
|--------------------------------------------------------------------------
|
| Panel ini dipakai role admin dan pemilik. Pelanggan tidak punya akses ke
| website — satu-satunya jembatan mereka ke sistem adalah REST API /api/v1
| (lihat routes/api.php).
|
| Data yang ditampilkan di sini berasal dari basis data yang sama dengan
| aplikasi mobile, sehingga antrean servis selalu sinkron.
|
*/

Route::get('/', fn () => redirect()->route('admin.dashboard'));

// --- Autentikasi ------------------------------------------------------
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('auth.login');
    Route::post('/login', [LoginController::class, 'login'])->name('auth.login.attempt');
});

// --- Panel Admin ------------------------------------------------------
Route::prefix('admin')->name('admin.')->group(function () {
    // Logout cukup butuh auth, tidak butuh role admin (mis. sesi pelanggan
    // yang tersangkut tetap bisa keluar dengan bersih).
    Route::post('/logout', [LoginController::class, 'logout'])
        ->middleware('auth')
        ->name('logout');

    Route::middleware(['auth', 'admin'])->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\Admin\DashboardController::class, 'index'])
            ->name('dashboard');

        // Manajemen slot & jadwal servis — prasyarat booking dari mobile.
        Route::get('/slot', [App\Http\Controllers\Admin\SlotController::class, 'index'])->name('slot.index');
        Route::post('/slot', [App\Http\Controllers\Admin\SlotController::class, 'store'])->name('slot.store');
        Route::put('/slot/{slot}', [App\Http\Controllers\Admin\SlotController::class, 'update'])->name('slot.update');
        Route::patch('/slot/{slot}/toggle', [App\Http\Controllers\Admin\SlotController::class, 'toggle'])->name('slot.toggle');

        // Verifikasi pesanan & penugasan mekanik.
        Route::get('/pesanan', [App\Http\Controllers\Admin\PesananController::class, 'index'])->name('pesanan.index');
        Route::get('/pesanan/{pesanan}', [App\Http\Controllers\Admin\PesananController::class, 'show'])->name('pesanan.show');
        Route::post('/pesanan/{pesanan}/terima', [App\Http\Controllers\Admin\PesananController::class, 'terima'])->name('pesanan.terima');
        Route::post('/pesanan/{pesanan}/tolak', [App\Http\Controllers\Admin\PesananController::class, 'tolak'])->name('pesanan.tolak');
        Route::patch('/pesanan/{pesanan}/selesai', [App\Http\Controllers\Admin\PesananController::class, 'selesai'])->name('pesanan.selesai');

        // Data mekanik (tanpa akun login).
        Route::get('/mekanik', [App\Http\Controllers\Admin\MekanikController::class, 'index'])->name('mekanik.index');

        // Profil admin/pemilik yang sedang login.
        Route::get('/profil', [App\Http\Controllers\Admin\ProfilController::class, 'show'])->name('profil.show');
        Route::put('/profil', [App\Http\Controllers\Admin\ProfilController::class, 'update'])->name('profil.update');
    });
});
