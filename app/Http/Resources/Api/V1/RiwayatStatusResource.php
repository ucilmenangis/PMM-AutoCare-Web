<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Histori perubahan status pesanan; `jenis_peristiwa` dan `metadata` hanya
 * dikirim bila ada agar app lama tetap dapat men-decode respons ini.
 */
class RiwayatStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = [
            'status' => $this->status,
            'jenis_peristiwa' => $this->jenis_peristiwa,
            'judul' => $this->resource->judul(),
            'waktu' => $this->waktu?->copy()->utc()->toIso8601ZuluString(),
        ];

        if ($this->keterangan !== null) {
            $data['keterangan'] = $this->keterangan;
        }

        // Detail domain deadline (versi, target lama/baru, alasan).
        if (! empty($this->metadata)) {
            $data['metadata'] = $this->metadata;
        }

        return $data;
    }
}
