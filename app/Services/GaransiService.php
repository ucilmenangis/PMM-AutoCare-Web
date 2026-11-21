<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\DetailLayanan;
use App\Models\MetodeBayar;
use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\RiwayatStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Aturan tambahan untuk pesanan garansi: Bukan Garansi dan lunas otomatis Rp 0. */
class GaransiService
{
    public function __construct(private PersetujuanTambahanService $persetujuan) {}

    /**
     * Tandai keluhan bukan garansi: jasa kembali menunggu persetujuan dengan
     * harga master, sparepart tidak diubah.
     */
    public function bukanGaransi(Pesanan $pesanan, string $alasan, int $idAdmin): Pesanan
    {
        return DB::transaction(function () use ($pesanan, $alasan, $idAdmin): Pesanan {
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();

            if ($segar->id_pesanan_asal === null) {
                throw new ApiException(
                    'Pesanan ini bukan pesanan garansi.',
                    'BUKAN_PESANAN_GARANSI',
                    422,
                    ['kode' => 'BUKAN_PESANAN_GARANSI'],
                );
            }

            if (! in_array($segar->status, [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN], true)) {
                throw new ApiException(
                    'Bukan Garansi hanya dapat ditandai saat pesanan diterima atau dikerjakan.',
                    'STATUS_TIDAK_SESUAI',
                    422,
                    ['kode' => 'STATUS_TIDAK_SESUAI', 'status_saat_ini' => $segar->status],
                );
            }

            if ($segar->bukan_garansi) {
                throw new ApiException(
                    'Pesanan ini sudah ditandai bukan garansi.',
                    'BUKAN_GARANSI_SUDAH',
                    422,
                    ['kode' => 'BUKAN_GARANSI_SUDAH'],
                );
            }

            $jenis = $this->persetujuan->jenisUntukStatus($segar);
            $batas = $this->persetujuan->batasJawabBaru($jenis);

            foreach ($segar->detailLayanan()->with('layanan')->lockForUpdate()->get() as $detail) {
                // Snapshot baru dari harga master; bila master hilang, pakai snapshot lama.
                $harga = (float) ($detail->layanan?->harga_jasa ?? $detail->harga_jasa);

                $detail->update([
                    'harga_jasa' => $harga,
                    'subtotal' => $harga * (int) $detail->jumlah,
                    'status_persetujuan' => DetailLayanan::PERSETUJUAN_MENUNGGU,
                    'jenis_persetujuan' => $jenis,
                    'batas_jawab_at' => $batas,
                    'diingatkan_at' => null,
                    'diputuskan_at' => null,
                    'ditolak_otomatis' => false,
                    'alasan_pelanggan' => null,
                    'ditanggung_bengkel' => false,
                    'alasan_ditanggung' => null,
                    'kerusakan_lain' => true,
                ]);
            }

            $segar->update([
                'bukan_garansi' => true,
                'alasan_bukan_garansi' => $alasan,
            ]);

            $this->persetujuan->hitungUlangTotal($segar);

            $segar->riwayatStatus()->create([
                'status' => $segar->status,
                'jenis_peristiwa' => RiwayatStatus::PERISTIWA_BUKAN_GARANSI,
                'keterangan' => $alasan,
                'diubah_oleh' => $idAdmin,
                'waktu' => now(),
            ]);

            $segar->notifikasi()->create([
                'judul' => 'Bukan Garansi',
                'pesan' => "Pesanan {$segar->kode_pesanan} ditandai bukan garansi: {$alasan}. "
                    .'Jasa dihitung dengan harga normal dan menunggu persetujuan Anda.',
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return $segar->load(['detailLayanan.layanan', 'detailSparepart.sparepart', 'pembayaran.metode']);
        });
    }

    /** Garansi selesai dengan total Rp 0 langsung dicatat lunas memakai metode Garansi. */
    public function lunaskanBilaNol(Pesanan $pesanan, ?int $idUser = null): bool
    {
        return DB::transaction(function () use ($pesanan): bool {
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();

            $tidakPerluLunas = $segar->id_pesanan_asal === null
                || $segar->status !== Pesanan::STATUS_SELESAI
                || $segar->selesai_dengan_catatan
                || (float) $segar->total_biaya !== 0.0
                || $this->persetujuan->jumlahMenunggu($segar) > 0
                || $segar->pembayaran()->lockForUpdate()->first()?->sudahLunas();

            if ($tidakPerluLunas) {
                return false;
            }

            $metode = MetodeBayar::where('jenis', MetodeBayar::JENIS_GARANSI)->first();

            if ($metode === null) {
                Log::error('Metode bayar Garansi tidak ditemukan; lunas otomatis dilewati.', [
                    'id_pesanan' => $segar->id_pesanan,
                ]);

                return false;
            }

            $segar->pembayaran()->updateOrCreate([], [
                'id_metode' => $metode->id_metode,
                'jumlah' => 0,
                'status_bayar' => Pembayaran::STATUS_LUNAS,
                'waktu_bayar' => now(),
                'diverifikasi_oleh' => null,
                'catatan' => 'Otomatis oleh sistem: garansi Rp 0.',
            ]);

            $segar->notifikasi()->create([
                'judul' => 'Garansi Lunas',
                'jenis' => Notifikasi::JENIS_PEMBAYARAN_LUNAS,
                'pesan' => "Pesanan {$segar->kode_pesanan} selesai sebagai garansi Rp 0 dan tercatat lunas.",
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return true;
        });
    }
}
