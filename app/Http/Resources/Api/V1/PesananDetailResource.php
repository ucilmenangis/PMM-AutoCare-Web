<?php

namespace App\Http\Resources\Api\V1;

use App\Services\DeadlineService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Detail lengkap satu pesanan; `deadline` null berarti belum ada deadline,
 * dan total hanya dihitung dari sparepart yang disetujui.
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
            'mobil' => ($mobil = $this->kendaraan()) ? new MobilResource($mobil) : null,
            'slot' => $this->slot ? new SlotRingkasResource($this->slot) : null,
            'detail_layanan' => DetailLayananResource::collection($this->detailLayanan),
            'detail_sparepart' => DetailSparepartResource::collection($this->detailSparepart),
            'total_biaya' => (float) $this->total_biaya,
            // Countdown dihitung server agar jam perangkat tidak jadi acuan.
            'deadline' => app(DeadlineService::class)->hitungCountdown($this->resource),
            'pembayaran' => $this->pembayaran ? new PembayaranResource($this->pembayaran) : null,
            'penugasan' => PengerjaanResource::collection($this->pengerjaan),
            'datang_at' => $this->datang_at?->copy()->utc()->toIso8601ZuluString(),
            'tidak_datang_at' => $this->tidak_datang_at?->copy()->utc()->toIso8601ZuluString(),
            'siap_dicek_at' => $this->siap_dicek_at?->copy()->utc()->toIso8601ZuluString(),
            'servis_ulang' => $this->servis_ulang,
            'selesai_dengan_catatan' => (bool) $this->selesai_dengan_catatan,
            'catatan_selesai' => $this->catatan_selesai,
            'dapat_berhenti' => $this->dapatBerhenti(),
            'tes_akhir' => $this->tesAkhir ? [
                'mekanik' => $this->tesAkhir->mekanik?->nama,
                'catatan' => $this->tesAkhir->catatan,
                'waktu' => $this->tesAkhir->waktu?->copy()->utc()->toIso8601ZuluString(),
                'putaran' => $this->tesAkhir->putaran,
            ] : null,
            'batas_ambil_at' => $this->batas_ambil_at?->copy()->utc()->toIso8601ZuluString(),
            'hari_inap' => $this->hari_inap,
            'denda_inap' => (float) $this->denda_inap,
            'pesanan_asal' => $this->pesananAsal ? [
                'id_pesanan' => $this->pesananAsal->id_pesanan,
                'kode_pesanan' => $this->pesananAsal->kode_pesanan,
            ] : null,
            'bukan_garansi' => (bool) $this->bukan_garansi,
            'alasan_bukan_garansi' => $this->alasan_bukan_garansi,
            'garansi_sampai' => $this->garansiSampai()?->utc()->toIso8601ZuluString(),
            'dapat_ajukan_garansi' => $this->dapatAjukanGaransi(),
            // Null bila tombol garansi bisa dipakai atau pesanan memang tidak punya garansi.
            'alasan_garansi' => $this->garansiSampai() === null ? null : $this->alasanGaransi(),
            'dapat_dibatalkan' => $this->dapatDibatalkan(),
        ];
    }
}
