<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Pesanan;
use Illuminate\Support\Facades\DB;

class PemeriksaanService
{
    public function putuskan(Pesanan $pesanan, int $idUser, ?string $alasan = null): Pesanan
    {
        return DB::transaction(function () use ($pesanan, $idUser, $alasan): Pesanan {
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();
            if ($segar->status !== Pesanan::STATUS_SIAP_DICEK) {
                throw new ApiException('Pesanan belum siap dicek. Tunggu informasi dari bengkel.', 'STATUS_TIDAK_SESUAI', 422, [
                    'kode' => 'STATUS_TIDAK_SESUAI',
                    'status_saat_ini' => $segar->status,
                ]);
            }
            app(BiayaInapService::class)->perbarui($segar);
            $segar->refresh();

            $bermasalah = $alasan !== null;
            $segar->update([
                'status' => $bermasalah ? Pesanan::STATUS_DIKERJAKAN : Pesanan::STATUS_SELESAI,
                'servis_ulang' => $segar->servis_ulang + ($bermasalah ? 1 : 0),
            ]);
            if ($bermasalah) {
                $segar->pengerjaan()->whereNull('dilepas_at')->update(['waktu_selesai' => null]);
            }
            $segar->riwayatStatus()->create([
                'status' => $segar->status,
                'jenis_peristiwa' => $bermasalah ? 'servis_ulang' : 'status_changed',
                'keterangan' => $bermasalah ? $alasan : 'Pelanggan menyatakan mobil sudah oke.',
                'diubah_oleh' => $idUser,
                'waktu' => now(),
            ]);

            return $segar;
        });
    }
}
