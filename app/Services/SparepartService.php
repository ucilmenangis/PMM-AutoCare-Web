<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\DetailSparepart;
use App\Models\Pesanan;
use App\Models\Sparepart;
use Illuminate\Support\Facades\DB;

/**
 * Pencatatan pemakaian sparepart; server memvalidasi dan mengurangi stok.
 * Seluruh perubahan dibungkus transaksi dan mengunci baris agar stok tidak minus.
 */
class SparepartService
{
    public function __construct(private PersetujuanTambahanService $persetujuan) {}

    /**
     * Catat pemakaian sparepart pada pesanan.
     * Sebelum dikerjakan langsung masuk tagihan; saat dikerjakan menunggu persetujuan pelanggan sebelum stok berkurang.
     *
     * @throws ApiException bila sparepart tidak ada atau stok tidak cukup
     */
    public function catatPemakaian(
        Pesanan $pesanan,
        int $idSparepart,
        int $jumlah,
        ?string $alasan = null,
        bool $ditanggungBengkel = false,
        ?string $alasanDitanggung = null,
    ): DetailSparepart {
        return DB::transaction(function () use ($pesanan, $idSparepart, $jumlah, $alasan, $ditanggungBengkel, $alasanDitanggung) {
            $statusAwal = $pesanan->status;
            $pesanan = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();
            if ($pesanan->status !== $statusAwal) {
                throw new ApiException('Status pesanan sudah berubah.', 'STATUS_TIDAK_SESUAI', 422);
            }
            if ($pesanan->status === Pesanan::STATUS_DITERIMA && $pesanan->datang_at === null) {
                app(PesananService::class)->tandaiDatang($pesanan, auth()->id());
            }
            $sparepart = Sparepart::whereKey($idSparepart)->lockForUpdate()->first();

            if ($sparepart === null) {
                throw new ApiException('Sparepart tidak ditemukan.', 'NOT_FOUND', 404, ['kode' => 'NOT_FOUND']);
            }

            $this->pastikanStokCukup($sparepart, $jumlah);

            if ($ditanggungBengkel && $pesanan->servis_ulang < 1) {
                throw new ApiException(
                    'Sparepart ditanggung bengkel hanya untuk pesanan yang sudah servis ulang.',
                    'DITANGGUNG_TIDAK_BOLEH',
                    422,
                    ['kode' => 'DITANGGUNG_TIDAK_BOLEH'],
                );
            }

            $perluPersetujuan = ! $ditanggungBengkel
                && in_array($pesanan->status, [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN], true);
            $jenis = $this->persetujuan->jenisUntukStatus($pesanan);
            $subtotal = $ditanggungBengkel ? 0 : (float) $sparepart->harga * $jumlah;

            $detail = $pesanan->detailSparepart()->create([
                'id_sparepart' => $sparepart->id_sparepart,
                'jumlah' => $jumlah,
                // Snapshot harga agar perubahan master tidak mengubah nota berjalan.
                'harga' => $sparepart->harga,
                'subtotal' => $subtotal,
                'alasan' => $alasan,
                'status_persetujuan' => $perluPersetujuan
                    ? DetailSparepart::PERSETUJUAN_MENUNGGU
                    : DetailSparepart::PERSETUJUAN_DISETUJUI,
                'jenis_persetujuan' => $perluPersetujuan ? $jenis : null,
                'batas_jawab_at' => $perluPersetujuan ? $this->persetujuan->batasJawabBaru($jenis) : null,
                'ditanggung_bengkel' => $ditanggungBengkel,
                'alasan_ditanggung' => $ditanggungBengkel ? $alasanDitanggung : null,
            ]);

            if ($perluPersetujuan) {
                $this->persetujuan->kabariDitambah($pesanan, $detail, "{$sparepart->nama} {$jumlah} {$sparepart->satuan}");
            } else {
                $sparepart->decrement('stok', $jumlah);
                $this->hitungUlangTotal($pesanan);
            }

            return $detail->setRelation('sparepart', $sparepart);
        });
    }

    /**
     * Keputusan pelanggan atas sparepart tambahan yang menunggu persetujuan.
     *
     * @throws ApiException bila baris tidak ada, sudah diputuskan, atau stok tidak cukup
     */
    public function putuskanPersetujuan(Pesanan $pesanan, int $idDetail, bool $setuju, ?string $alasanPelanggan = null, bool $dicatatAdmin = false): DetailSparepart
    {
        $detail = $this->persetujuan->putuskan(
            $pesanan,
            $pesanan->detailSparepart(),
            $idDetail,
            $setuju,
            'Sparepart',
            $alasanPelanggan,
            function (DetailSparepart $detail): void {
                $sparepart = Sparepart::whereKey($detail->id_sparepart)->lockForUpdate()->firstOrFail();
                $this->pastikanStokCukup($sparepart, $detail->jumlah);
                $sparepart->decrement('stok', $detail->jumlah);
            },
            dicatatAdmin: $dicatatAdmin,
        );

        return $detail->load('sparepart');
    }

    /** Tandai sparepart ditanggung bengkel (Rp 0) atau kembalikan ke harga normal. */
    public function tandaiDitanggung(Pesanan $pesanan, int $idDetail, bool $ditanggung, ?string $alasan = null): DetailSparepart
    {
        return DB::transaction(function () use ($pesanan, $idDetail, $ditanggung, $alasan) {
            $detail = $pesanan->detailSparepart()->with('sparepart')->whereKey($idDetail)->lockForUpdate()->first();

            if ($detail === null) {
                throw new ApiException('Sparepart tidak ditemukan pada pesanan ini.', 'NOT_FOUND', 404, ['kode' => 'NOT_FOUND']);
            }

            $detail->update([
                'ditanggung_bengkel' => $ditanggung,
                'alasan_ditanggung' => $ditanggung ? $alasan : null,
                'subtotal' => $ditanggung ? 0 : (float) $detail->harga * $detail->jumlah,
                'status_persetujuan' => DetailSparepart::PERSETUJUAN_DISETUJUI,
                'batas_jawab_at' => null,
            ]);

            $this->hitungUlangTotal($pesanan);

            return $detail;
        });
    }

    /**
     * Batalkan pemakaian sparepart, stok dikembalikan bila sudah sempat berkurang.
     *
     * @return bool true bila stok dikembalikan ke persediaan
     *
     * @throws ApiException bila baris pemakaian tidak ditemukan
     */
    public function hapusPemakaian(Pesanan $pesanan, int $idDetail): bool
    {
        return DB::transaction(function () use ($pesanan, $idDetail) {
            $detail = $pesanan->detailSparepart()
                ->whereKey($idDetail)
                ->lockForUpdate()
                ->first();

            if ($detail === null) {
                throw new ApiException(
                    'Data pemakaian sparepart tidak ditemukan pada pesanan ini.',
                    'NOT_FOUND',
                    404,
                    ['kode' => 'NOT_FOUND'],
                );
            }

            // Stok hanya pernah berkurang untuk baris yang sudah disetujui.
            $stokKembali = $detail->status_persetujuan === DetailSparepart::PERSETUJUAN_DISETUJUI;

            if ($stokKembali) {
                Sparepart::whereKey($detail->id_sparepart)->lockForUpdate()->first()?->increment('stok', $detail->jumlah);
            }

            $detail->delete();

            $this->hitungUlangTotal($pesanan);

            return $stokKembali;
        });
    }

    /**
     * Hitung ulang total_biaya dari rincian sumbernya, bukan increment/decrement,
     * agar tidak melenceng bila ada operasi yang gagal di tengah jalan.
     */
    public function hitungUlangTotal(Pesanan $pesanan): void
    {
        $this->persetujuan->hitungUlangTotal($pesanan);
    }

    /** @throws ApiException */
    private function pastikanStokCukup(Sparepart $sparepart, int $jumlah): void
    {
        if ($sparepart->stok < $jumlah) {
            throw new ApiException(
                "Stok {$sparepart->nama} tidak cukup. Tersedia {$sparepart->stok} {$sparepart->satuan}.",
                'STOK_TIDAK_CUKUP',
                422,
                ['kode' => 'STOK_TIDAK_CUKUP'],
            );
        }
    }
}
