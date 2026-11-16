<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Profil pelanggan untuk register, login, GET /profil, dan PUT /profil;
 * `id` di sini adalah id_pelanggan.
 */
class PelangganResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id_pelanggan,
            'nama' => $this->nama,
            'email' => $this->user?->email,
            'no_hp' => $this->no_hp,
            'alamat' => $this->alamat,
            'tidak_datang_30_hari' => $this->tidakDatang30Hari(),
            'diblokir_sampai' => $this->diblokirSampai()?->utc()->toIso8601ZuluString(),
        ];
    }
}
