<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Rincian layanan pada pesanan; `harga_jasa` diambil dari snapshot
 * tb_detail_layanan agar nilai pesanan lama tidak berubah saat tarif naik.
 */
class DetailLayananResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_detail' => $this->id_detail,
            'id_layanan' => $this->id_layanan,
            'nama_layanan' => $this->layanan?->nama_layanan,
            'jumlah' => (int) $this->jumlah,
            'harga_jasa' => (float) $this->harga_jasa,
            'subtotal' => (float) $this->subtotal,
            'status_persetujuan' => $this->status_persetujuan,
            'jenis_persetujuan' => $this->jenis_persetujuan,
            'batas_jawab_at' => $this->batas_jawab_at?->copy()->utc()->toIso8601ZuluString(),
            'ditolak_otomatis' => (bool) $this->ditolak_otomatis,
            'dicatat_admin' => (bool) $this->dicatat_admin,
            'alasan' => $this->alasan,
            'alasan_pelanggan' => $this->alasan_pelanggan,
            'ditanggung_bengkel' => (bool) $this->ditanggung_bengkel,
            'alasan_ditanggung' => $this->alasan_ditanggung,
            'kerusakan_lain' => (bool) $this->kerusakan_lain,
        ];
    }
}
