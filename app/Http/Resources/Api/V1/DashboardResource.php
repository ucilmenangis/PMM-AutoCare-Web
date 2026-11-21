<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ringkasan beranda mobile: nama pelanggan, servis aktif dengan jejak
 * riwayat_status, riwayat servis selesai, dan jumlah mobil.
 */
class DashboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $pelanggan = $this->resource['pelanggan'];
        $servisAktif = $this->resource['servis_aktif'];
        $riwayat = $this->resource['riwayat'];

        return [
            'nama' => $pelanggan->nama,
            'jumlah_mobil' => $pelanggan->mobil()->count(),
            'timezone' => config('app.business_timezone'),
            'servis_aktif' => $servisAktif ? $this->formatServisAktif($servisAktif) : null,
            'riwayat' => $riwayat->map(fn ($pesanan) => $this->formatRiwayat($pesanan))->values(),
        ];
    }

    private function formatServisAktif($pesanan): array
    {
        return [
            'id_pesanan' => $pesanan->id_pesanan,
            'kode_pesanan' => $pesanan->kode_pesanan,
            'status' => $pesanan->status,
            'servis_ulang' => $pesanan->servis_ulang,
            'selesai_dengan_catatan' => (bool) $pesanan->selesai_dengan_catatan,
            'bukan_garansi' => (bool) $pesanan->bukan_garansi,
            'alasan_bukan_garansi' => $pesanan->alasan_bukan_garansi,
            'dapat_berhenti' => $pesanan->dapatBerhenti(),
            'tes_akhir' => $pesanan->tesAkhir ? [
                'mekanik' => $pesanan->tesAkhir->mekanik?->nama,
                'catatan' => $pesanan->tesAkhir->catatan,
                'waktu' => $pesanan->tesAkhir->waktu?->copy()->utc()->toIso8601ZuluString(),
            ] : null,
            'mobil' => [
                'merk' => $pesanan->kendaraan()->merk,
                'tipe' => $pesanan->kendaraan()->tipe,
                'plat_nomor' => $pesanan->kendaraan()->plat_nomor,
            ],
            'riwayat_status' => $pesanan->riwayatStatus->map(fn ($r) => [
                'status' => $r->status,
                'judul' => $r->judul(),
                'keterangan' => $r->keterangan,
                'waktu' => $r->waktu?->copy()->utc()->toIso8601ZuluString(),
            ])->values(),
        ];
    }

    private function formatRiwayat($pesanan): array
    {
        return [
            'id_pesanan' => $pesanan->id_pesanan,
            'kode_pesanan' => $pesanan->kode_pesanan,
            'status' => $pesanan->status,
            'selesai_dengan_catatan' => (bool) $pesanan->selesai_dengan_catatan,
            'bukan_garansi' => (bool) $pesanan->bukan_garansi,
            'alasan_bukan_garansi' => $pesanan->alasan_bukan_garansi,
            'catatan_selesai' => $pesanan->catatan_selesai,
            'mobil' => [
                'merk' => $pesanan->kendaraan()->merk,
                'tipe' => $pesanan->kendaraan()->tipe,
                'plat_nomor' => $pesanan->kendaraan()->plat_nomor,
            ],
            'total_biaya' => (float) $pesanan->total_biaya,
            'waktu_pesan' => $pesanan->waktu_pesan?->copy()->utc()->toIso8601ZuluString(),
        ];
    }
}
