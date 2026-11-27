<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Rincian sparepart pada pesanan dan nota. */
class DetailSparepartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_detail' => $this->id_detail,
            'nama' => $this->sparepart?->nama,
            'satuan' => $this->sparepart?->satuan,
            'jumlah' => (int) $this->jumlah,
            'harga' => (float) $this->harga,
            'subtotal' => (float) $this->subtotal,
            'alasan' => $this->alasan,
            'status_persetujuan' => $this->status_persetujuan,
            'jenis_persetujuan' => $this->jenis_persetujuan,
            'batas_jawab_at' => $this->batas_jawab_at?->copy()->utc()->toIso8601ZuluString(),
            'ditolak_otomatis' => (bool) $this->ditolak_otomatis,
            'dicatat_admin' => (bool) $this->dicatat_admin,
            'alasan_pelanggan' => $this->alasan_pelanggan,
            'ditanggung_bengkel' => (bool) $this->ditanggung_bengkel,
            'alasan_ditanggung' => $this->alasan_ditanggung,
        ];
    }
}
