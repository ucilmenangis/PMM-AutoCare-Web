<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\LayananController;
use App\Http\Controllers\Api\V1\MobilController;
use App\Http\Controllers\Api\V1\NotaController;
use App\Http\Controllers\Api\V1\NotifikasiController;
use App\Http\Controllers\Api\V1\PesananController;
use App\Http\Controllers\Api\V1\ProfilController;
use App\Http\Controllers\Api\V1\SlotController;
use App\Http\Responses\ApiResponse;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Mobile: PMM AutoCare (v1)
|--------------------------------------------------------------------------
|
| Prefix versi menjaga kompatibilitas app lama. Route publik: auth/register,
| auth/login, layanan, slot (baca). Sisanya wajib Bearer token Sanctum.
|
*/

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    // --- Publik -------------------------------------------------------
    // auth dibatasi lebih ketat (anti brute force).
    Route::middleware('throttle:auth')->group(function () {
        Route::post('auth/register', [AuthController::class, 'register']);
        Route::post('auth/login', [AuthController::class, 'login']);
        // Verifikasi email (aktif saat OTP_AKTIF=true); 404 FITUR_NONAKTIF bila mati.
        Route::post('auth/verifikasi-otp', [AuthController::class, 'verifikasiOtp']);
        Route::post('auth/kirim-ulang-otp', [AuthController::class, 'kirimUlangOtp']);
        Route::post('auth/lupa-password', [AuthController::class, 'lupaPassword']);
        Route::post('auth/reset-password', [AuthController::class, 'resetPassword']);
    });

    Route::get('aturan', fn () => ApiResponse::success([
        'batas_batal_menit' => config('app.batas_batal_menit'),
        'batas_ambil_hari' => config('app.batas_ambil_hari'),
        'denda_inap_per_hari' => config('app.denda_inap_per_hari'),
        'garansi_hari' => config('app.garansi_hari'),
    ], 'Aturan bengkel'));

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

        // Endpoint mobile khusus pelanggan; admin/pemilik tidak boleh memakainya.
        Route::middleware('api.role:pelanggan')->group(function () {
            Route::get('dashboard', [DashboardController::class, 'index']);

            Route::get('profil', [ProfilController::class, 'show']);
            Route::put('profil', [ProfilController::class, 'update']);
            Route::post('profil/verifikasi-email', [ProfilController::class, 'verifikasiEmail']);
            Route::post('profil/batalkan-email-baru', [ProfilController::class, 'batalkanEmailBaru']);

            Route::get('mobil', [MobilController::class, 'index']);
            Route::post('mobil', [MobilController::class, 'store']);
            Route::put('mobil/{id}', [MobilController::class, 'update'])->whereNumber('id');
            Route::delete('mobil/{id}', [MobilController::class, 'destroy'])->whereNumber('id');

            Route::post('pesanan', [PesananController::class, 'store']);
            Route::get('pesanan', [PesananController::class, 'index']);
            Route::get('pesanan/{id}', [PesananController::class, 'show'])->whereNumber('id');
            Route::get('pesanan/{id}/riwayat-status', [PesananController::class, 'riwayatStatus'])->whereNumber('id');
            Route::patch('pesanan/{id}/batal', [PesananController::class, 'batal'])->whereNumber('id');
            Route::post('pesanan/{id}/cek-oke', [PesananController::class, 'cekOke'])->whereNumber('id');
            Route::post('pesanan/{id}/cek-bermasalah', [PesananController::class, 'cekBermasalah'])->whereNumber('id');
            Route::post('pesanan/{id}/berhenti', [PesananController::class, 'berhenti'])->whereNumber('id');
            Route::post('pesanan/{id}/garansi', [PesananController::class, 'garansi'])->whereNumber('id');
            Route::get('pesanan/{id}/nota', [NotaController::class, 'show'])->whereNumber('id');
            Route::post('pesanan/{id}/sparepart/{detail}/setujui', [PesananController::class, 'setujuiSparepart'])
                ->whereNumber(['id', 'detail']);
            Route::post('pesanan/{id}/sparepart/{detail}/tolak', [PesananController::class, 'tolakSparepart'])
                ->whereNumber(['id', 'detail']);
            Route::post('pesanan/{id}/layanan/{detail}/setujui', [PesananController::class, 'setujuiLayanan'])
                ->whereNumber(['id', 'detail']);
            Route::post('pesanan/{id}/layanan/{detail}/tolak', [PesananController::class, 'tolakLayanan'])
                ->whereNumber(['id', 'detail']);

            Route::get('notifikasi', [NotifikasiController::class, 'index']);
            Route::patch('notifikasi/{id}/baca', [NotifikasiController::class, 'baca'])->whereNumber('id');
        });
    });
});
