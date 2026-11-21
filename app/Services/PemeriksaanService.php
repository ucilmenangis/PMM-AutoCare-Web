<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Pesanan;
use App\Models\RiwayatStatus;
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

            app(GaransiService::class)->lunaskanBilaNol($segar, $idUser);

            return $segar;
        });
    }

    /**
     * Pelanggan berhenti setelah pernah servis ulang: pesanan selesai dengan
     * catatan. Denda inap dihitung terakhir sebelum status berubah.
     */
    public function berhenti(Pesanan $pesanan, int $idUser, string $alasan): Pesanan
    {
        return DB::transaction(function () use ($pesanan, $idUser, $alasan): Pesanan {
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();

            if ($segar->status !== Pesanan::STATUS_SIAP_DICEK) {
                throw new ApiException('Status pesanan sudah berubah. Muat ulang halaman.', 'STATUS_TIDAK_SESUAI', 422, [
                    'kode' => 'STATUS_TIDAK_SESUAI',
                    'status_saat_ini' => $segar->status,
                ]);
            }

            if ($segar->servis_ulang < 1) {
                throw new ApiException(
                    'Berhenti hanya bisa setelah perbaikan ulang dan saat mobil siap dicek.',
                    'BERHENTI_TIDAK_BOLEH',
                    422,
                    ['kode' => 'BERHENTI_TIDAK_BOLEH'],
                );
            }

            app(BiayaInapService::class)->perbarui($segar);
            $segar->refresh();

            $segar->update([
                'status' => Pesanan::STATUS_SELESAI,
                'selesai_dengan_catatan' => true,
                'catatan_selesai' => $alasan,
            ]);

            $segar->riwayatStatus()->create([
                'status' => Pesanan::STATUS_SELESAI,
                'jenis_peristiwa' => RiwayatStatus::PERISTIWA_BERHENTI,
                'keterangan' => $alasan,
                'diubah_oleh' => $idUser,
                'waktu' => now(),
            ]);

            $segar->notifikasi()->create([
                'judul' => 'Selesai dengan Catatan',
                'pesan' => "Pesanan {$segar->kode_pesanan} selesai dengan catatan: {$alasan}. "
                    .'Garansi tidak berlaku untuk pesanan ini.',
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return $segar;
        });
    }
}
