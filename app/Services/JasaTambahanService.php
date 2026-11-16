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

    public function tambah(Pesanan $pesanan, int $idLayanan, string $alasan): DetailLayanan
    {
        return DB::transaction(function () use ($pesanan, $idLayanan, $alasan) {
            $pesanan = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();
            if (! in_array($pesanan->status, [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN], true)) {
                throw new ApiException('Status pesanan sudah berubah.', 'STATUS_TIDAK_SESUAI', 422);
            }
            if ($pesanan->status === Pesanan::STATUS_DITERIMA && $pesanan->datang_at === null) {
                app(PesananService::class)->tandaiDatang($pesanan, auth()->id());
            }
            $layanan = JenisLayanan::whereKey($idLayanan)->where('aktif', true)->firstOrFail();
            $jenis = $this->persetujuan->jenisUntukStatus($pesanan);

            $detail = $pesanan->detailLayanan()->create([
                'id_layanan' => $layanan->id_layanan,
                'jumlah' => 1,
                // Snapshot tarif agar perubahan master tidak mengubah tagihan berjalan.
                'harga_jasa' => $pesanan->id_pesanan_asal === null ? $layanan->harga_jasa : 0,
                'subtotal' => $pesanan->id_pesanan_asal === null ? $layanan->harga_jasa : 0,
                'alasan' => $alasan,
                'status_persetujuan' => DetailLayanan::PERSETUJUAN_MENUNGGU,
                'jenis_persetujuan' => $jenis,
                'batas_jawab_at' => $this->persetujuan->batasJawabBaru($jenis),
            ]);

            $this->persetujuan->kabariDitambah($pesanan, $detail, "jasa {$layanan->nama_layanan}");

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

    /** @throws ApiException */
    public function putuskan(Pesanan $pesanan, int $idDetail, bool $setuju, ?string $alasanPelanggan = null): DetailLayanan
    {
        $detail = $this->persetujuan->putuskan(
            $pesanan,
            $pesanan->detailLayanan(),
            $idDetail,
            $setuju,
            'Jasa',
            $alasanPelanggan,
        );

        return $detail->load('layanan');
    }
}
