<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\DetailLayananResource;
use App\Http\Resources\Api\V1\DetailSparepartResource;
use App\Http\Resources\Api\V1\PembayaranResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pesanan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Nota digital: tanggalnya memakai waktu selesai servis, bukan jadwal slot,
 * karena mobil bisa datang lebih awal dan walk-in tidak punya slot.
 */
class NotaController extends Controller
{
    /**
     * GET /api/v1/pesanan/{id}/nota
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $pesanan = Pesanan::with([
            'mobil', 'slot', 'pelanggan', 'pengerjaan.mekanik', 'pembayaran.metode',
            'detailLayanan' => fn ($q) => $q->disetujui()->with('layanan'),
            'detailSparepart' => fn ($q) => $q->disetujui()->with('sparepart'),
        ])->find($id);

        if ($pesanan === null) {
            throw new ApiException('Pesanan tidak ditemukan.', 'NOT_FOUND', 404, ['kode' => 'NOT_FOUND']);
        }

        if ($pesanan->id_pelanggan !== $request->user()->pelanggan->id_pelanggan) {
            throw new ApiException(
                'Anda tidak berhak mengakses nota ini.',
                'FORBIDDEN',
                403,
                ['kode' => 'FORBIDDEN'],
            );
        }

        // total_biaya dibaca dari kolom pesanan (tidak dihitung ulang),
        // nilainya dijaga konsisten server saat rincian berubah.
        $subtotalJasa = (float) $pesanan->detailLayanan->sum('subtotal');
        $subtotalSparepart = (float) $pesanan->detailSparepart->sum('subtotal');
        $selesai = $pesanan->riwayatStatus()
            ->where('status', Pesanan::STATUS_SELESAI)
            ->reorder('waktu', 'desc')
            ->first();

        return ApiResponse::success([
            'id_pesanan' => $pesanan->id_pesanan,
            'kode_pesanan' => $pesanan->kode_pesanan,
            'pesanan_asal' => $pesanan->pesananAsal ? [
                'id_pesanan' => $pesanan->pesananAsal->id_pesanan,
                'kode_pesanan' => $pesanan->pesananAsal->kode_pesanan,
            ] : null,
            'bukan_garansi' => (bool) $pesanan->bukan_garansi,
            'alasan_bukan_garansi' => $pesanan->alasan_bukan_garansi,
            'status' => $pesanan->status,
            'selesai_dengan_catatan' => (bool) $pesanan->selesai_dengan_catatan,
            'catatan_selesai' => $pesanan->catatan_selesai,
            'tanggal_slot' => $pesanan->slot?->tanggal?->format('Y-m-d'),
            'waktu_selesai' => $selesai?->waktu?->copy()->utc()->toIso8601ZuluString(),
            'nama_pelanggan' => $pesanan->pelanggan?->nama,
            'nama_mekanik' => $pesanan->namaTimMekanik(),
            'mobil' => ($mobil = $pesanan->kendaraan()) ? [
                'plat_nomor' => $mobil->plat_nomor,
                'merk' => $mobil->merk,
                'tipe' => $mobil->tipe,
            ] : null,
            'detail_layanan' => DetailLayananResource::collection($pesanan->detailLayanan),
            'detail_sparepart' => DetailSparepartResource::collection($pesanan->detailSparepart),
            'subtotal_jasa' => $subtotalJasa,
            'subtotal_sparepart' => $subtotalSparepart,
            'hari_inap' => $pesanan->hari_inap,
            'denda_inap' => (float) $pesanan->denda_inap,
            'total_biaya' => (float) $pesanan->total_biaya,
            'pembayaran' => $pesanan->pembayaran ? new PembayaranResource($pesanan->pembayaran) : null,
        ], 'Nota pesanan');
    }
}
