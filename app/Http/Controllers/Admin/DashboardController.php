<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mekanik;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Support\WaktuBisnis;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Dashboard admin: ringkasan aktivitas bengkel hari ini, dihitung dari server. */
class DashboardController extends Controller
{
    /** Jumlah antrean per halaman pada panel "Pesanan Masuk". */
    private const int ANTREAN_PER_HALAMAN = 5;

    public function index(Request $request): View
    {
        return view('index', [
            'ringkasan' => $this->ringkasanHariIni(),
            'slotHariIni' => $this->slotHariIni(),
            'pesananMasuk' => $this->pesananMasuk($request),
            'menungguKedatangan' => Pesanan::with('pelanggan')
                ->where('status', Pesanan::STATUS_DITERIMA)
                ->whereNull('datang_at')
                ->orderBy('waktu_pesan')
                ->limit(5)
                ->get(),
            'daftarMekanik' => $this->daftarMekanik(),
        ]);
    }

    /**
     * Empat angka kartu statistik.
     *
     * @return array<string, int>
     */
    private function ringkasanHariIni(): array
    {
        // "Hari ini" mengikuti kalender bisnis (WIB). `whereDate(..., today())`
        // akan salah antara 00:00–07:00 WIB karena UTC masih hari kemarin.
        $hariIni = WaktuBisnis::tanggalHariIni();
        [$mulaiUtc, $berikutnyaUtc] = WaktuBisnis::utcBounds($hariIni);

        return [
            'total_booking_hari_ini' => Pesanan::where('waktu_pesan', '>=', $mulaiUtc)
                ->where('waktu_pesan', '<', $berikutnyaUtc)
                ->count(),
            'menunggu_antrean' => Pesanan::where('status', Pesanan::STATUS_MENUNGGU)->count(),
            'sedang_dikerjakan' => Pesanan::where('status', Pesanan::STATUS_DIKERJAKAN)->count(),
            // Diambil dari waktu pesanan ditandai selesai di riwayat, bukan
            // updated_at yang ikut berubah setiap pesanan disentuh.
            'selesai_hari_ini' => Pesanan::where('status', Pesanan::STATUS_SELESAI)
                ->whereHas('riwayatStatus', fn ($q) => $q
                    ->where('status', Pesanan::STATUS_SELESAI)
                    ->where('waktu', '>=', $mulaiUtc)
                    ->where('waktu', '<', $berikutnyaUtc))
                ->count(),
            // pesanan aktif yang deadline-nya terlewat, angka ini
            // yang memicu tindakan reschedule, bukan sekadar statistik.
            'lewat_deadline' => Pesanan::whereNotNull('target_selesai_at')
                ->whereNotIn('status', [
                    Pesanan::STATUS_SELESAI,
                    Pesanan::STATUS_DITOLAK,
                    Pesanan::STATUS_DIBATALKAN,
                ])
                ->where('target_selesai_at', '<', now())
                ->count(),
        ];
    }

    /**
     * Slot jadwal hari ini beserta sisa kuotanya.
     *
     * @return Collection<int, SlotJadwal>
     */
    private function slotHariIni(): Collection
    {
        return SlotJadwal::whereDate('tanggal', WaktuBisnis::tanggalHariIni())
            ->orderBy('jam_mulai')
            ->get();
    }

    /**
     * Antrean pesanan yang menunggu tindakan admin, urut FIFO dan
     * dinomori lintas halaman (`antrean`).
     */
    private function pesananMasuk(Request $request): LengthAwarePaginator
    {
        return Pesanan::with(['pelanggan', 'mobil', 'slot', 'detailLayanan.layanan'])
            ->where('status', Pesanan::STATUS_MENUNGGU)
            ->orderBy('waktu_pesan')
            ->orderBy('id_pesanan')
            ->paginate(self::ANTREAN_PER_HALAMAN, ['*'], 'antrean')
            ->appends($request->query());
    }

    /**
     * Mekanik aktif, dengan jumlah tugas yang belum selesai (pembantu yang
     * sudah dilepas tidak dihitung).
     */
    private function daftarMekanik(): Collection
    {
        return Mekanik::with('keahlian')
            ->withCount(['pengerjaan as tugas_berjalan' => fn ($query) => $query->tugasBerjalan()])
            ->where('aktif', true)
            ->orderBy('nama')
            ->get();
    }
}
