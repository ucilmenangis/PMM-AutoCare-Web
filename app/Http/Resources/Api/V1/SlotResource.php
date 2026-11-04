<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Slot jadwal; `sisa_kuota` dihitung server, bukan disimpan di basis data.
 */
class SlotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_slot' => $this->id_slot,
            'tanggal' => $this->tanggal->format('Y-m-d'),
            'jam_mulai' => substr((string) $this->jam_mulai, 0, 5),
            'jam_selesai' => substr((string) $this->jam_selesai, 0, 5),
            'kapasitas' => $this->kapasitasEfektif(),
            'terisi' => (int) $this->terisi,
            'sisa_kuota' => $this->sisa_kuota,
        ];
    }
}
