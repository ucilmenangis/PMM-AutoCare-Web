<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\DetailLayanan;
use App\Models\JenisLayanan;
use App\Models\Pesanan;
use Illuminate\Support\Facades\DB;

/**
 * Jasa yang ditemukan mekanik saat pesanan dikerjakan. Tidak langsung ditagih:
 * pelanggan menyetujui atau menolaknya, sama seperti sparepart tambahan.
 */
class JasaTambahanService
{
    public function __construct(private PersetujuanTambahanService $persetujuan) {}

    public function tambah(Pesanan $pesanan, int $idLayanan, string $alasan, bool $kerusakanLain = false): DetailLayanan
    {
        return DB::transaction(function () use ($pesanan, $idLayanan, $alasan, $kerusakanLain) {
            $pesanan = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();
            if (! in_array($pesanan->status, [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN], true)) {
                throw new ApiException('Status pesanan sudah berubah.', 'STATUS_TIDAK_SESUAI', 422);
            }
            if ($pesanan->status === Pesanan::STATUS_DITERIMA && $pesanan->datang_at === null) {
                app(PesananService::class)->tandaiDatang($pesanan, auth()->id());
            }
            $layanan = JenisLayanan::whereKey($idLayanan)->where('aktif', true)->firstOrFail();
            $jenis = $this->persetujuan->jenisUntukStatus($pesanan);

            // Jasa garansi dan servis ulang gratis, jadi langsung disetujui; kerusakan lain dan
            // pesanan Bukan Garansi tetap ditagih dan menunggu jawaban pelanggan.
            $gratis = ($pesanan->id_pesanan_asal !== null && ! $pesanan->bukan_garansi)
                || ($pesanan->servis_ulang > 0 && ! $kerusakanLain);
            $perluPersetujuan = ! $gratis;
            $harga = $gratis ? 0 : $layanan->harga_jasa;

            $detail = $pesanan->detailLayanan()->create([
                'id_layanan' => $layanan->id_layanan,
                'jumlah' => 1,
                // Snapshot tarif agar perubahan master tidak mengubah tagihan berjalan.
                'harga_jasa' => $harga,
                'subtotal' => $harga,
                'alasan' => $alasan,
                'status_persetujuan' => $perluPersetujuan
                    ? DetailLayanan::PERSETUJUAN_MENUNGGU
                    : DetailLayanan::PERSETUJUAN_DISETUJUI,
                'jenis_persetujuan' => $perluPersetujuan ? $jenis : null,
                'batas_jawab_at' => $perluPersetujuan ? $this->persetujuan->batasJawabBaru($jenis) : null,
                'ditanggung_bengkel' => $pesanan->servis_ulang > 0 && ! $kerusakanLain,
                'alasan_ditanggung' => $pesanan->servis_ulang > 0 && ! $kerusakanLain ? $alasan : null,
                'kerusakan_lain' => $kerusakanLain,
            ]);

            if ($perluPersetujuan) {
                $this->persetujuan->kabariDitambah($pesanan, $detail, "jasa {$layanan->nama_layanan}");
            }

            return $detail->setRelation('layanan', $layanan);
        });
    }

    /**
     * Batalkan jasa tambahan yang dicatat saat dikerjakan. Jasa dari booking awal
     * tidak lewat jalur ini, karena layanan awal diubah lewat Ubah Pesanan.
     *
     * @throws ApiException bila baris tidak ada atau bukan jasa tambahan
     */
    public function hapus(Pesanan $pesanan, int $idDetail): DetailLayanan
    {
        return DB::transaction(function () use ($pesanan, $idDetail) {
            $detail = $pesanan->detailLayanan()->with('layanan')->whereKey($idDetail)->lockForUpdate()->first();

            if ($detail === null) {
                throw new ApiException('Jasa tidak ditemukan pada pesanan ini.', 'NOT_FOUND', 404, ['kode' => 'NOT_FOUND']);
            }

            if ($detail->alasan === null) {
                throw new ApiException(
                    'Jasa dari pesanan awal tidak dapat dibatalkan saat dikerjakan. Hanya jasa tambahan yang bisa dibatalkan.',
                    'BUKAN_JASA_TAMBAHAN',
                    422,
                    ['kode' => 'BUKAN_JASA_TAMBAHAN'],
                );
            }

            $detail->delete();
            $this->persetujuan->hitungUlangTotal($pesanan);

            return $detail;
        });
    }

    /** Tandai jasa ditanggung bengkel (Rp 0) atau kembalikan ke harga normal. */
    public function tandaiDitanggung(Pesanan $pesanan, int $idDetail, bool $ditanggung, ?string $alasan = null): DetailLayanan
    {
        return DB::transaction(function () use ($pesanan, $idDetail, $ditanggung, $alasan) {
            $detail = $pesanan->detailLayanan()->with('layanan')->whereKey($idDetail)->lockForUpdate()->first();

            if ($detail === null) {
                throw new ApiException('Jasa tidak ditemukan pada pesanan ini.', 'NOT_FOUND', 404, ['kode' => 'NOT_FOUND']);
            }

            $detail->update([
                'ditanggung_bengkel' => $ditanggung,
                'alasan_ditanggung' => $ditanggung ? $alasan : null,
                'subtotal' => $ditanggung ? 0 : (float) $detail->harga_jasa * $detail->jumlah,
                'status_persetujuan' => DetailLayanan::PERSETUJUAN_DISETUJUI,
                'batas_jawab_at' => null,
            ]);

            $this->persetujuan->hitungUlangTotal($pesanan);

            return $detail;
        });
    }

    /** @throws ApiException */
    public function putuskan(Pesanan $pesanan, int $idDetail, bool $setuju, ?string $alasanPelanggan = null, bool $dicatatAdmin = false): DetailLayanan
    {
        $detail = $this->persetujuan->putuskan(
            $pesanan,
            $pesanan->detailLayanan(),
            $idDetail,
            $setuju,
            'Jasa',
            $alasanPelanggan,
            dicatatAdmin: $dicatatAdmin,
        );

        return $detail->load('layanan');
    }
}
