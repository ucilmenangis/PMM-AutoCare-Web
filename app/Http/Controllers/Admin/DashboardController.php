<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mekanik;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use Illuminate\View\View;

/**
 * Dashboard Admin — ringkasan aktivitas bengkel hari ini.
 *
 * Seluruh data dihitung di server dari basis data yang sama dengan yang
 * dipakai aplikasi mobile, sehingga apa yang dilihat admin adalah kondisi
 * nyata antrean servis.
 */
class DashboardController extends Controller
{
    public function index(): View
    {
        return view('index', [
            'ringkasan' => $this->ringkasanHariIni(),
            'slotHariIni' => $this->slotHariIni(),
            'pesananMasuk' => $this->pesananMasuk(),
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
        return [
            'total_booking_hari_ini' => Pesanan::whereDate('waktu_pesan', today())->count(),
            'menunggu_antrean' => Pesanan::where('status', Pesanan::STATUS_MENUNGGU)->count(),
            'sedang_dikerjakan' => Pesanan::where('status', Pesanan::STATUS_DIKERJAKAN)->count(),
            'selesai_hari_ini' => Pesanan::where('status', Pesanan::STATUS_SELESAI)
                ->whereDate('updated_at', today())
                ->count(),
        ];
    }

    /**
     * Slot jadwal hari ini beserta sisa kuotanya.
     *
     * @return \Illuminate\Support\Collection<int, SlotJadwal>
     */
    private function slotHariIni()
    {
        return SlotJadwal::whereDate('tanggal', today())
            ->orderBy('jam_mulai')
            ->get();
    }

    /**
     * Pesanan yang menunggu tindakan admin, terlama menunggu lebih dulu.
     *
     * @return \Illuminate\Support\Collection<int, Pesanan>
     */
    private function pesananMasuk()
    {
        return Pesanan::with(['pelanggan', 'mobil', 'slot', 'detailLayanan.layanan'])
            ->where('status', Pesanan::STATUS_MENUNGGU)
            ->orderBy('waktu_pesan')
            ->get();
    }

    /**
     * Daftar mekanik aktif; status ditentukan dari ada/tidaknya
     * pengerjaan yang belum selesai.
     *
     * @return \Illuminate\Support\Collection<int, Mekanik>
     */
    private function daftarMekanik()
    {
        return Mekanik::withCount(['pengerjaan as tugas_berjalan' => function ($query) {
            $query->whereHas('pesanan', function ($q) {
                $q->whereIn('status', [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN]);
            });
        }])
            ->where('aktif', true)
            ->orderBy('nama')
            ->get();
    }
}
