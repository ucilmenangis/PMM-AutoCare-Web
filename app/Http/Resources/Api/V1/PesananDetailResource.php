<?php

namespace App\Http\Resources\Api\V1;

use App\Services\DeadlineService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Detail lengkap satu pesanan (konsep_api.md § 6.3).
 *
 * `deadline` berisi countdown dari server (PRD fitur deadline § 7.1) dan
 * bernilai null bila pesanan belum diberi deadline — app harus menampilkan
 * fallback informatif, bukan countdown palsu.
 *
 * `pembayaran` berisi data bila admin sudah mencatat pembayaran, dan null bila belum dibayar.
 * `detail_sparepart` memuat semua baris beserta `status_persetujuan`; total hanya dari yang disetujui.
 */
class PesananDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_pesanan' => $this->id_pesanan,
            'kode_pesanan' => $this->kode_pesanan,
            'status' => $this->status,
            'status_terakhir_diubah' => $this->riwayatStatus
                ->last()?->waktu?->copy()->utc()->toIso8601ZuluString(),
            'keluhan' => $this->keluhan,
            'mobil' => $this->mobil ? new MobilResource($this->mobil) : null,
            'slot' => $this->slot ? new SlotRingkasResource($this->slot) : null,
            'detail_layanan' => DetailLayananResource::collection($this->detailLayanan),
            'detail_sparepart' => DetailSparepartResource::collection($this->detailSparepart),
            'total_biaya' => (float) $this->total_biaya,
            // Countdown dihitung server agar jam perangkat tidak jadi acuan.
            'deadline' => app(DeadlineService::class)->hitungCountdown($this->resource),
            'pembayaran' => $this->pembayaran ? new PembayaranResource($this->pembayaran) : null,
            'penugasan' => PengerjaanResource::collection($this->pengerjaan),
            'dapat_dibatalkan' => $this->dapatDibatalkan(),
        ];
    }
}
