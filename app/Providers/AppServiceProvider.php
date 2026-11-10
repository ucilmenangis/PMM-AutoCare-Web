<?php

namespace App\Providers;

use App\Models\Mekanik;
use App\Models\Pesanan;
use App\Models\User;
use App\Policies\PesananDeadlinePolicy;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureRateLimiting();
        $this->configureTanggalIndonesia();
        $this->configureDataBersamaSidebar();
        $this->configurePolicyDeadline();
    }

    /**
     * Policy deadline servis: otorisasi berbasis role + ownership, bukan ID request;
     * hanya admin operasional yang boleh mengubah, pemilik read-only.
     */
    private function configurePolicyDeadline(): void
    {
        Gate::policy(Pesanan::class, PesananDeadlinePolicy::class);

        // Panel web: pemilik hanya membaca, admin yang mengubah. View memakai gate ini
        // untuk menyembunyikan tombol yang pasti ditolak middleware admin.only.
        Gate::define('kelola-panel', fn (User $user): bool => $user->role === User::ROLE_ADMIN);
    }

    /**
     * Nama hari/bulan berbahasa Indonesia untuk tanggal di panel admin.
     */
    private function configureTanggalIndonesia(): void
    {
        Carbon::setLocale('id');
    }

    /**
     * Data bersama panel admin (badge antrean sidebar, status mekanik) lewat view composer,
     * agar tidak diulang di setiap controller.
     */
    private function configureDataBersamaSidebar(): void
    {
        // Sengaja hanya view halaman (bukan '*') agar partial seperti header,
        // footer, dan alert tidak ikut menjalankan query berulang.
        ViewFacade::composer([
            'index',
            'laporan.index',
            'schedule.index',
            'pesanan.index',
            'pesanan.show',
            'mekanik.index',
            'pelanggan.index',
            'profil.index',
            'layanan.index',
        ], function (View $view) {
            $view->with([
                'jumlahMenunggu' => Pesanan::where('status', Pesanan::STATUS_MENUNGGU)->count(),
                'jumlahMekanik' => Mekanik::where('aktif', true)->count(),
                'jumlahBertugas' => Mekanik::where('aktif', true)
                    ->whereHas('pengerjaan', fn ($q) => $q->tugasBerjalan())
                    ->count(),
            ]);
        });
    }

    /**
     * Batas permintaan API; melebihi batas menghasilkan 429 dengan kode RATE_LIMIT.
     * Endpoint auth dibatasi lebih ketat karena rawan percobaan berulang.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id_user ?: $request->ip());
        });

        RateLimiter::for('auth', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });
    }
}
