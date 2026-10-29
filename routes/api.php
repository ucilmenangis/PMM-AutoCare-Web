<?php

use App\Http\Controllers\Api\V1\Admin\DeadlineController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\LayananController;
use App\Http\Controllers\Api\V1\MobilController;
use App\Http\Controllers\Api\V1\NotaController;
use App\Http\Controllers\Api\V1\NotifikasiController;
use App\Http\Controllers\Api\V1\PesananController;
use App\Http\Controllers\Api\V1\ProfilController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SlotController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Mobile — PMM AutoCare (v1)
|--------------------------------------------------------------------------
|
| Kontrak lengkap: .docs/backend/konsep_api.md
|
| Satu backend dipakai bersama aplikasi mobile (role pelanggan) dan website
| (role admin/pemilik). Prefix versi menjaga kompatibilitas app lama saat
| struktur berubah. Endpoint admin/pemilik ditambahkan pada fase website.
|
| Route publik: auth/register, auth/login, layanan, slot (baca).
| Sisanya wajib menyertakan Bearer token Sanctum.
|
*/

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    // --- Publik -------------------------------------------------------
    // auth dibatasi lebih ketat (anti brute force).
    Route::middleware('throttle:auth')->group(function () {
        Route::post('auth/register', [AuthController::class, 'register']);
        Route::post('auth/login', [AuthController::class, 'login']);
    });

    Route::get('layanan', [LayananController::class, 'index']);
    Route::get('layanan/{id}', [LayananController::class, 'show'])->whereNumber('id');

    // Wajib didaftarkan SEBELUM slot/{id} agar tidak tertangkap sebagai {id}.
    Route::get('slot/tanggal-tersedia', [SlotController::class, 'tanggalTersedia']);
    Route::get('slot', [SlotController::class, 'index']);
    Route::get('slot/{id}', [SlotController::class, 'show'])->whereNumber('id');

    // --- Perlu token --------------------------------------------------
    Route::middleware('auth:sanctum')->group(function () {
        // Logout berlaku untuk semua role yang sudah punya token.
        Route::post('auth/logout', [AuthController::class, 'logout']);

        // --- Endpoint aplikasi mobile (khusus pelanggan) ---------------
        // Seluruh endpoint di bawah mengasumsikan profil pelanggan ada,
        // sehingga admin/pemilik tidak boleh memakainya.
        Route::middleware('api.role:pelanggan')->group(function () {
            Route::get('dashboard', [DashboardController::class, 'index']);

            Route::get('profil', [ProfilController::class, 'show']);
            Route::put('profil', [ProfilController::class, 'update']);

            Route::get('mobil', [MobilController::class, 'index']);
            Route::post('mobil', [MobilController::class, 'store']);
            Route::put('mobil/{id}', [MobilController::class, 'update'])->whereNumber('id');
            Route::delete('mobil/{id}', [MobilController::class, 'destroy'])->whereNumber('id');

            Route::post('pesanan', [PesananController::class, 'store']);
            Route::get('pesanan', [PesananController::class, 'index']);
            Route::get('pesanan/{id}', [PesananController::class, 'show'])->whereNumber('id');
            Route::get('pesanan/{id}/riwayat-status', [PesananController::class, 'riwayatStatus'])->whereNumber('id');
            Route::patch('pesanan/{id}/batal', [PesananController::class, 'batal'])->whereNumber('id');
            Route::get('pesanan/{id}/nota', [NotaController::class, 'show'])->whereNumber('id');
            Route::post('pesanan/{id}/sparepart/{detail}/setujui', [PesananController::class, 'setujuiSparepart'])
                ->whereNumber(['id', 'detail']);
            Route::post('pesanan/{id}/sparepart/{detail}/tolak', [PesananController::class, 'tolakSparepart'])
                ->whereNumber(['id', 'detail']);

            Route::get('notifikasi', [NotifikasiController::class, 'index']);
            Route::patch('notifikasi/{id}/baca', [NotifikasiController::class, 'baca'])->whereNumber('id');
        });

        // --- Operasional admin (PRD fitur deadline § 7.3, § 7.4) ----------
        // Middleware hanya menyaring "staf bengkel" (admin/pemilik); siapa
        // yang boleh MENGUBAH ditentukan policy, karena pemilik bersifat
        // read-only sedangkan pelanggan tidak boleh masuk sama sekali.
        Route::prefix('admin')->middleware('api.role:admin,pemilik')->group(function () {
            // Didaftarkan SEBELUM pesanan/{id} agar "overdue" tidak
            // tertangkap sebagai id pesanan.
            Route::get('pesanan/overdue', [DeadlineController::class, 'overdue']);

            Route::get('pesanan/{id}/deadline', [DeadlineController::class, 'show'])->whereNumber('id');
            Route::post('pesanan/{id}/deadline', [DeadlineController::class, 'store'])->whereNumber('id');
            // Path persis PRD § 7.4 (tanpa segmen `deadline`), agar kontrak
            // yang dipegang mobile tidak menyimpang dari dokumen.
            Route::post('pesanan/{id}/reschedule', [DeadlineController::class, 'reschedule'])->whereNumber('id');
        });

        Route::prefix('reports')->middleware('reports')->group(function () {
            Route::get('transactions', [ReportController::class, 'transactions']);
            Route::get('productivity', [ReportController::class, 'productivity']);
            Route::get('non-cash-ratio', [ReportController::class, 'nonCashRatio']);
        });
    });
});
