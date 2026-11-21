<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Baris daftar riwayat pesanan; data slot diratakan ke tingkat atas,
 * bukan sebagai objek bersarang.
 */
class PesananRingkasResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_pesanan' => $this->id_pesanan,
            'kode_pesanan' => $this->kode_pesanan,
            'id_pesanan_asal' => $this->id_pesanan_asal,
            'bukan_garansi' => (bool) $this->bukan_garansi,
            'alasan_bukan_garansi' => $this->alasan_bukan_garansi,
            'mobil' => ($mobil = $this->kendaraan()) ? [
                'merk' => $mobil->merk,
                'tipe' => $mobil->tipe,
                'plat_nomor' => $mobil->plat_nomor,
            ] : null,
            'tanggal_slot' => $this->slot?->tanggal?->format('Y-m-d'),
            'jam_mulai' => $this->slot ? substr((string) $this->slot->jam_mulai, 0, 5) : null,
            'jam_selesai' => $this->slot ? substr((string) $this->slot->jam_selesai, 0, 5) : null,
            'status' => $this->status,
            'selesai_dengan_catatan' => (bool) $this->selesai_dengan_catatan,
            'total_biaya' => (float) $this->total_biaya,
            'waktu_pesan' => $this->waktu_pesan?->copy()->utc()->toIso8601ZuluString(),
        ];
    }
}
