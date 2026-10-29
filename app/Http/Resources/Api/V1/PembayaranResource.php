<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Status pembayaran pesanan, dicatat admin saat pelanggan membayar di bengkel. */
class PembayaranResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_pembayaran' => $this->id_pembayaran,
            'status_bayar' => $this->status_bayar,
            'jumlah' => (float) $this->jumlah,
            'metode' => $this->metode?->nama_metode,
            'jenis_metode' => $this->metode?->jenis,
            'waktu_bayar' => $this->waktu_bayar?->copy()->utc()->toIso8601ZuluString(),
        ];
    }
}
