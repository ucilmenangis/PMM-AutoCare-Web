<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Histori perubahan status pesanan (konsep_api.md § 6.4, PRD fitur
 * deadline § 7.2).
 *
 * Sejak fitur deadline ada, satu timeline memuat dua jenis baris:
 * perubahan status biasa dan peristiwa deadline. Field `jenis_peristiwa`
 * dan `metadata` membedakannya.
 *
 * Keduanya bersifat OPSIONAL dan hanya dikirim bila ada, sehingga app versi
 * lama yang belum mengenalnya tetap dapat men-decode respons ini.
 *
 * `mekanik` hanya diisi bila perubahan status berkaitan dengan penugasan
 * mekanik (mis. saat pesanan mulai dikerjakan).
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
