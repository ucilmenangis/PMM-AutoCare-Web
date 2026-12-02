<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\JasaTambahanController;
use App\Http\Controllers\Admin\JawabanPersetujuanController;
use App\Http\Controllers\Admin\LaporanController;
use App\Http\Controllers\Admin\LayananController;
use App\Http\Controllers\Admin\MekanikController;
use App\Http\Controllers\Admin\PelangganController;
use App\Http\Controllers\Admin\PemasokController;
use App\Http\Controllers\Admin\PembayaranController;
use App\Http\Controllers\Admin\PembelianController;
use App\Http\Controllers\Admin\PencarianController;
use App\Http\Controllers\Admin\PenugasanMekanikController;
use App\Http\Controllers\Admin\PesananController;
use App\Http\Controllers\Admin\PesananKedatanganController;
use App\Http\Controllers\Admin\PesananStatusController;
use App\Http\Controllers\Admin\ProfilController;
use App\Http\Controllers\Admin\SlotController;
use App\Http\Controllers\Admin\SparepartController;
use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rute Website: Panel Admin & Pemilik Bengkel
|--------------------------------------------------------------------------
|
| Pemilik hanya membaca panel; perubahan data operasional dibatasi admin.
| Pelanggan hanya memakai REST API /api/v1.
|
*/

Route::get('/', fn () => redirect()->route('admin.dashboard'));
Route::get('/pmm-autocare/download/');
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('auth.login');
    Route::post('/login', [LoginController::class, 'login'])->name('auth.login.panel');
});

Route::prefix('admin')->name('admin.')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])
        ->middleware('auth')
        ->name('logout');

    Route::middleware(['auth', 'admin'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::middleware('pemilik')->group(function () {
            // Laporan berisi angka keuangan: hanya pemilik, admin tidak melihat menunya.
            Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
            Route::get('/laporan/pdf', [LaporanController::class, 'pdf'])->name('laporan.pdf');
        });

        Route::get('/slot', [SlotController::class, 'index'])->name('slot.index');
        Route::get('/pesanan', [PesananController::class, 'index'])->name('pesanan.index');
        Route::get('/pesanan/{pesanan}', [PesananController::class, 'show'])
            ->whereNumber('pesanan')
            ->name('pesanan.show');
        Route::get('/sparepart', [SparepartController::class, 'index'])->name('sparepart.index');
        Route::get('/sparepart/{sparepart}/kartu-stok', [SparepartController::class, 'kartuStok'])
            ->whereNumber('sparepart')
            ->name('sparepart.kartu-stok');
        Route::get('/pemasok', [PemasokController::class, 'index'])->name('pemasok.index');
        Route::get('/pembelian', [PembelianController::class, 'index'])->name('pembelian.index');
        // Saran harus didaftarkan sebelum {pembelian} agar tidak tertangkap sebagai id.
        Route::get('/pembelian/saran', [PembelianController::class, 'saran'])->name('pembelian.saran');
        Route::get('/pembelian/{pembelian}', [PembelianController::class, 'show'])
            ->whereNumber('pembelian')
            ->name('pembelian.show');
        Route::get('/layanan', [LayananController::class, 'index'])->name('layanan.index');
        Route::get('/mekanik', [MekanikController::class, 'index'])->name('mekanik.index');
        Route::get('/pelanggan', [PelangganController::class, 'index'])->name('pelanggan.index');
        Route::get('/cari', [PencarianController::class, 'index'])->middleware('throttle:60,1')->name('cari');
        Route::get('/profil', [ProfilController::class, 'show'])->name('profil.show');
        // Profil milik sendiri: pemilik juga boleh mengubah data dan password-nya.
        Route::put('/profil', [ProfilController::class, 'update'])->name('profil.update');

        Route::middleware('admin.only')->group(function () {
            // Slot digenerate command `slot:buat-otomatis` tiap 00:00 WIB;
            // admin hanya mengedit kuota/waktu dan membuka-menutup slot.
            Route::put('/slot/{slot}', [SlotController::class, 'update'])->name('slot.update');
            Route::patch('/slot/{slot}/toggle', [SlotController::class, 'toggle'])->name('slot.toggle');
            // Pelanggan: hanya ubah dan hapus info akun; akun dibuat dari aplikasi.
            Route::put('/pelanggan/{pelanggan}', [PelangganController::class, 'update'])
                ->whereNumber('pelanggan')
                ->name('pelanggan.update');
            Route::delete('/pelanggan/{pelanggan}', [PelangganController::class, 'destroy'])
                ->whereNumber('pelanggan')
                ->name('pelanggan.destroy');
            Route::patch('/pelanggan/{pelanggan}/buka-blokir', [PelangganController::class, 'bukaBlokir'])->name('pelanggan.buka-blokir');

            Route::get('/pesanan/buat', [PesananController::class, 'create'])->name('pesanan.create');
            Route::post('/pesanan', [PesananController::class, 'store'])->name('pesanan.store');
            Route::get('/pesanan/{pesanan}/ubah', [PesananController::class, 'edit'])->name('pesanan.edit');
            Route::put('/pesanan/{pesanan}', [PesananController::class, 'update'])->name('pesanan.update');
            Route::delete('/pesanan/{pesanan}', [PesananController::class, 'destroy'])->name('pesanan.destroy');
            Route::post('/pesanan/{pesanan}/terima', [PesananStatusController::class, 'terima'])->name('pesanan.terima');
            Route::post('/pesanan/{pesanan}/tolak', [PesananStatusController::class, 'tolak'])->name('pesanan.tolak');
            Route::post('/pesanan/{pesanan}/reschedule', [PesananStatusController::class, 'rescheduleDeadline'])
                ->name('pesanan.reschedule');
            Route::patch('/pesanan/{pesanan}/kerjakan', [PesananStatusController::class, 'kerjakan'])->name('pesanan.kerjakan');
            Route::patch('/pesanan/{pesanan}/selesai', [PesananStatusController::class, 'selesai'])->name('pesanan.selesai');
            Route::patch('/pesanan/{pesanan}/berhenti', [PesananStatusController::class, 'berhenti'])->name('pesanan.berhenti');
            Route::post('/pesanan/{pesanan}/bukan-garansi', [PesananStatusController::class, 'bukanGaransi'])->name('pesanan.bukan-garansi');
            Route::post('/pesanan/{pesanan}/cek-oke', [PesananStatusController::class, 'cekOke'])->name('pesanan.cek-oke');
            Route::post('/pesanan/{pesanan}/cek-bermasalah', [PesananStatusController::class, 'cekBermasalah'])->name('pesanan.cek-bermasalah');
            Route::post('/pesanan/{pesanan}/sparepart', [PesananController::class, 'catatSparepart'])->name('pesanan.sparepart.store');
            Route::delete('/pesanan/{pesanan}/sparepart/{detail}', [PesananController::class, 'hapusSparepart'])->name('pesanan.sparepart.destroy');
            Route::post('/pesanan/{pesanan}/sparepart/{detail}/jawaban', [JawabanPersetujuanController::class, 'sparepart'])
                ->whereNumber('detail')
                ->name('pesanan.sparepart.jawaban');
            Route::post('/pesanan/{pesanan}/layanan/{detail}/jawaban', [JawabanPersetujuanController::class, 'layanan'])
                ->whereNumber('detail')
                ->name('pesanan.layanan.jawaban');
            Route::post('/pesanan/{pesanan}/layanan', [JasaTambahanController::class, 'store'])->name('pesanan.layanan.store');
            Route::delete('/pesanan/{pesanan}/layanan/{detail}', [JasaTambahanController::class, 'destroy'])
                ->whereNumber('detail')
                ->name('pesanan.layanan.destroy');
            Route::patch('/pesanan/{pesanan}/layanan/{detail}/ditanggung', [JasaTambahanController::class, 'tandaiDitanggung'])
                ->whereNumber('detail')
                ->name('pesanan.layanan.ditanggung');
            Route::patch('/pesanan/{pesanan}/sparepart/{detail}/ditanggung', [PesananController::class, 'tandaiSparepartDitanggung'])
                ->whereNumber('detail')
                ->name('pesanan.sparepart.ditanggung');
            Route::post('/pesanan/{pesanan}/pembayaran', [PembayaranController::class, 'store'])->name('pesanan.pembayaran.store');
            Route::delete('/pesanan/{pesanan}/pembayaran', [PembayaranController::class, 'destroy'])->name('pesanan.pembayaran.destroy');
            Route::patch('/pesanan/{pesanan}/datang', [PesananKedatanganController::class, 'datang'])->name('pesanan.datang');
            Route::patch('/pesanan/{pesanan}/tidak-datang', [PesananKedatanganController::class, 'tidakDatang'])->name('pesanan.tidak-datang');
            Route::patch('/pesanan/{pesanan}/maafkan', [PesananKedatanganController::class, 'maafkan'])->name('pesanan.maafkan');
            Route::patch('/pesanan/{pesanan}/walk-in', [PesananKedatanganController::class, 'walkIn'])->name('pesanan.walk-in');
            Route::get('/pesanan/{pesanan}/mekanik-tidak-tersedia', [PesananController::class, 'mekanikTidakTersedia'])
                ->whereNumber('pesanan')
                ->name('pesanan.mekanik.tidak-tersedia');
            Route::post('/pesanan/{pesanan}/mekanik', [PenugasanMekanikController::class, 'store'])->name('pesanan.mekanik.store');
            Route::delete('/pesanan/{pesanan}/mekanik/{pengerjaan}', [PenugasanMekanikController::class, 'destroy'])->name('pesanan.mekanik.destroy');
            Route::put('/pesanan/{pesanan}/mekanik/penanggung-jawab', [PenugasanMekanikController::class, 'gantiPenanggungJawab'])->name('pesanan.mekanik.penanggung-jawab');

            Route::post('/layanan', [LayananController::class, 'store'])->name('layanan.store');
            Route::put('/layanan/{layanan}', [LayananController::class, 'update'])->name('layanan.update');
            Route::delete('/layanan/{layanan}', [LayananController::class, 'destroy'])->name('layanan.destroy');
            Route::patch('/layanan/{layanan}/toggle', [LayananController::class, 'toggle'])->name('layanan.toggle');
            Route::post('/sparepart', [SparepartController::class, 'store'])->name('sparepart.store');
            Route::put('/sparepart/{sparepart}', [SparepartController::class, 'update'])->name('sparepart.update');
            Route::delete('/sparepart/{sparepart}', [SparepartController::class, 'destroy'])->name('sparepart.destroy');
            Route::patch('/sparepart/{sparepart}/koreksi-stok', [SparepartController::class, 'koreksiStok'])->name('sparepart.koreksi-stok');

            Route::post('/pemasok', [PemasokController::class, 'store'])->name('pemasok.store');
            Route::put('/pemasok/{pemasok}', [PemasokController::class, 'update'])->name('pemasok.update');
            Route::patch('/pemasok/{pemasok}/toggle', [PemasokController::class, 'toggle'])->name('pemasok.toggle');
            Route::delete('/pemasok/{pemasok}', [PemasokController::class, 'destroy'])->name('pemasok.destroy');

            Route::get('/pembelian/buat', [PembelianController::class, 'create'])->name('pembelian.create');
            Route::post('/pembelian', [PembelianController::class, 'store'])->name('pembelian.store');
            Route::delete('/pembelian/{pembelian}', [PembelianController::class, 'destroy'])->name('pembelian.destroy');
            Route::patch('/pembelian/{pembelian}/lunas', [PembelianController::class, 'lunas'])->name('pembelian.lunas');

            Route::post('/mekanik', [MekanikController::class, 'store'])->name('mekanik.store');
            Route::post('/mekanik/bulk', [MekanikController::class, 'bulk'])->name('mekanik.bulk');
            Route::put('/mekanik/{mekanik}', [MekanikController::class, 'update'])->name('mekanik.update');
            Route::patch('/mekanik/{mekanik}/toggle', [MekanikController::class, 'toggle'])->name('mekanik.toggle');
            Route::delete('/mekanik/{mekanik}', [MekanikController::class, 'destroy'])->name('mekanik.destroy');
        });
    });
});
