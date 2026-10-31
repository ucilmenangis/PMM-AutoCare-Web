<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Penugasan mekanik (konsep_api.md § 6.3).
 *
 * Model Pengerjaan dipetakan menjadi `id_penugasan` + data mekanik, karena
 * dokumen menyebutnya "penugasan" pada level API.
 */
class PengerjaanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_penugasan' => $this->id_pengerjaan,
            'nama_mekanik' => $this->mekanik?->nama,
            'spesialis' => $this->mekanik?->keahlian->first()?->keahlian,
            'keahlian' => $this->mekanik?->keahlian->pluck('keahlian')->values()->all() ?? [],
            'peran' => $this->peran,
            'dilepas' => $this->dilepas_at !== null,
            'waktu_mulai' => $this->waktu_mulai?->copy()->utc()->toIso8601ZuluString(),
            'waktu_selesai' => $this->waktu_selesai?->copy()->utc()->toIso8601ZuluString(),
            'catatan' => $this->catatan,
        ];
    }
}
