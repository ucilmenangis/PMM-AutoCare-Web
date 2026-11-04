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
            'id_layanan' => $this->id_layanan,
            'nama_layanan' => $this->layanan?->nama_layanan,
            'jumlah' => (int) $this->jumlah,
            'harga_jasa' => (float) $this->harga_jasa,
            'subtotal' => (float) $this->subtotal,
        ];
    }
}
