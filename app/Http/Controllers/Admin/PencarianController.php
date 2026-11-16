<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Support\WaktuBisnis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pencarian cepat pesanan untuk kolom pencarian global di header admin.
 * Hasil dibatasi agar ringan; daftar lengkap tetap ada di /admin/pesanan?q=...
 */
class PencarianController extends Controller
{
    private const BATAS_HASIL = 6;

    public function index(Request $request): JsonResponse
    {
        $kata = mb_substr(trim((string) $request->query('q')), 0, 100);

        // Ketikan 1 karakter terlalu ramai; klien memang baru memanggil di 2 karakter.
        if (mb_strlen($kata) < 2) {
            return response()->json(['status' => 'success', 'hasil' => []]);
        }

        $hasil = Pesanan::query()
            ->with(['pelanggan:id_pelanggan,nama', 'mobil:id_mobil,plat_nomor'])
            ->cari($kata)
            ->riwayat()
            ->limit(self::BATAS_HASIL)
            ->get()
            ->map(fn (Pesanan $pesanan) => [
                'kode' => $pesanan->kode_pesanan,
                'pelanggan' => $pesanan->pelanggan?->nama ?? '—',
                'plat' => $pesanan->kendaraan()?->plat_nomor ?? '—',
                'status' => $pesanan->status,
                'label_status' => $this->labelStatus($pesanan->status),
                'waktu' => $pesanan->waktu_pesan
                    ? WaktuBisnis::tampil($pesanan->waktu_pesan)->translatedFormat('d M Y, H:i')
                    : null,
                'url' => route('admin.pesanan.show', $pesanan),
            ]);

        return response()->json(['status' => 'success', 'hasil' => $hasil]);
    }

    private function labelStatus(string $status): string
    {
        return match ($status) {
            Pesanan::STATUS_MENUNGGU => 'Menunggu',
            Pesanan::STATUS_DITERIMA => 'Diterima',
            Pesanan::STATUS_DIKERJAKAN => 'Dikerjakan',
            Pesanan::STATUS_SIAP_DICEK => 'Siap Dicek',
            Pesanan::STATUS_SELESAI => 'Selesai',
            Pesanan::STATUS_DITOLAK => 'Ditolak',
            Pesanan::STATUS_DIBATALKAN => 'Dibatalkan',
            default => ucfirst($status),
        };
    }
}
