<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\DetailSparepart;
use App\Models\Notifikasi;
use App\Models\Pesanan;
use App\Models\Sparepart;
use App\Support\WaktuBisnis;
use Illuminate\Support\Facades\DB;

/**
 * Pencatatan pemakaian sparepart pada pesanan.
 *
 * Sesuai konsep_pemrograman.md § 4.5: server yang memvalidasi dan mengurangi
 * stok. Seluruh perubahan dibungkus transaksi dan mengunci baris sparepart
 * agar dua pencatatan bersamaan tidak membuat stok menjadi minus.
 */
class SparepartService
{
    /**
     * Catat pemakaian sparepart pada pesanan.
     *
     * Sebelum dikerjakan, sparepart langsung masuk tagihan dan stok berkurang.
     * Saat dikerjakan, baris menunggu persetujuan pelanggan dan stok baru berkurang setelah disetujui.
     *
     * @throws ApiException bila sparepart tidak ada atau stok tidak cukup
     */
    public function catatPemakaian(Pesanan $pesanan, int $idSparepart, int $jumlah): DetailSparepart
    {
        return DB::transaction(function () use ($pesanan, $idSparepart, $jumlah) {
            $sparepart = Sparepart::whereKey($idSparepart)->lockForUpdate()->first();

            if ($sparepart === null) {
                throw new ApiException('Sparepart tidak ditemukan.', 'NOT_FOUND', 404, ['kode' => 'NOT_FOUND']);
            }

            $this->pastikanStokCukup($sparepart, $jumlah);

            $perluPersetujuan = $pesanan->status === Pesanan::STATUS_DIKERJAKAN;

            $detail = $pesanan->detailSparepart()->create([
                'id_sparepart' => $sparepart->id_sparepart,
                'jumlah' => $jumlah,
                // Snapshot harga saat dipakai, agar perubahan harga master
                // tidak mengubah nota pesanan yang sudah berjalan.
                'harga' => $sparepart->harga,
                'subtotal' => (float) $sparepart->harga * $jumlah,
                'status_persetujuan' => $perluPersetujuan
                    ? DetailSparepart::PERSETUJUAN_MENUNGGU
                    : DetailSparepart::PERSETUJUAN_DISETUJUI,
                'batas_jawab_at' => $perluPersetujuan ? now()->addMinutes(config('app.persetujuan_batas_menit')) : null,
            ]);

            if ($perluPersetujuan) {
                $pesanan->notifikasi()->create([
                    'judul' => 'Persetujuan Sparepart Tambahan',
                    'jenis' => Notifikasi::JENIS_PERSETUJUAN_SPAREPART,
                    'pesan' => "Bengkel menambahkan {$sparepart->nama} {$jumlah} {$sparepart->satuan} "
                        .'senilai Rp '.number_format((float) $detail->subtotal, 0, ',', '.')." pada pesanan {$pesanan->kode_pesanan}. "
                        .'Jawab sebelum pukul '.WaktuBisnis::tampil($detail->batas_jawab_at)->format('H:i')
                        .' WIB, setelah itu otomatis ditolak.',
                    'waktu_kirim' => now(),
                    'dibaca' => false,
                ]);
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
    public function putuskanPersetujuan(Pesanan $pesanan, int $idDetail, bool $setuju): DetailSparepart
    {
        // Jawaban terlambat: langsung ditolak otomatis, tidak menunggu putaran scheduler.
        $terlambat = $pesanan->detailSparepart()->whereKey($idDetail)->first();
        if ($terlambat !== null && $this->tolakOtomatis($terlambat)) {
            throw new ApiException(
                'Batas waktu persetujuan sudah lewat, sparepart ini otomatis ditolak. Hubungi bengkel bila tetap ingin dipasang.',
                'PERSETUJUAN_KEDALUWARSA',
                422,
                ['kode' => 'PERSETUJUAN_KEDALUWARSA'],
            );
        }

        return DB::transaction(function () use ($pesanan, $idDetail, $setuju) {
            $detail = $pesanan->detailSparepart()->whereKey($idDetail)->lockForUpdate()->first();

            if ($detail === null) {
                throw new ApiException(
                    'Sparepart tidak ditemukan pada pesanan ini.',
                    'NOT_FOUND',
                    404,
                    ['kode' => 'NOT_FOUND'],
                );
            }

            if (! $detail->menungguPersetujuan()) {
                throw new ApiException(
                    'Sparepart ini sudah '.$detail->status_persetujuan.' dan tidak dapat diubah lagi.',
                    'PERSETUJUAN_SUDAH_DIPUTUSKAN',
                    422,
                    ['kode' => 'PERSETUJUAN_SUDAH_DIPUTUSKAN', 'status_persetujuan' => $detail->status_persetujuan],
                );
            }

            // Batas waktu lewat di antara pengecekan di atas dan kunci baris ini.
            if ($detail->lewatBatasJawab()) {
                throw new ApiException(
                    'Batas waktu persetujuan sudah lewat. Muat ulang pesanan.',
                    'PERSETUJUAN_KEDALUWARSA',
                    422,
                    ['kode' => 'PERSETUJUAN_KEDALUWARSA'],
                );
            }

            if ($setuju) {
                $sparepart = Sparepart::whereKey($detail->id_sparepart)->lockForUpdate()->firstOrFail();
                $this->pastikanStokCukup($sparepart, $detail->jumlah);
                $sparepart->decrement('stok', $detail->jumlah);
            }

            $detail->update([
                'status_persetujuan' => $setuju
                    ? DetailSparepart::PERSETUJUAN_DISETUJUI
                    : DetailSparepart::PERSETUJUAN_DITOLAK,
                'diputuskan_at' => now(),
            ]);

            $this->hitungUlangTotal($pesanan);

            return $detail->load('sparepart');
        });
    }

    /** Kirim satu pengingat untuk sparepart yang belum dijawab. Idempoten lewat `diingatkan_at`. */
    public function ingatkanPersetujuan(DetailSparepart $detail): bool
    {
        return DB::transaction(function () use ($detail) {
            $segar = DetailSparepart::with(['pesanan', 'sparepart'])->whereKey($detail->id_detail)->lockForUpdate()->first();

            if ($segar === null || ! $segar->menungguPersetujuan() || $segar->diingatkan_at !== null) {
                return false;
            }

            $segar->update(['diingatkan_at' => now()]);
            $segar->pesanan->notifikasi()->create([
                'judul' => 'Pengingat Persetujuan Sparepart',
                'jenis' => Notifikasi::JENIS_PERSETUJUAN_SPAREPART,
                'pesan' => "{$segar->sparepart?->nama} pada pesanan {$segar->pesanan->kode_pesanan} masih menunggu jawaban Anda. "
                    .'Otomatis ditolak pukul '.WaktuBisnis::tampil($segar->batas_jawab_at)->format('H:i').' WIB.',
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return true;
        });
    }

    /** Tolak otomatis sparepart yang melewati batas jawab. Stok dan total tidak berubah. */
    public function tolakOtomatis(DetailSparepart $detail): bool
    {
        return DB::transaction(function () use ($detail) {
            $segar = DetailSparepart::with(['pesanan', 'sparepart'])->whereKey($detail->id_detail)->lockForUpdate()->first();

            if ($segar === null || ! $segar->menungguPersetujuan() || ! $segar->lewatBatasJawab()) {
                return false;
            }

            $segar->update([
                'status_persetujuan' => DetailSparepart::PERSETUJUAN_DITOLAK,
                'diputuskan_at' => now(),
                'ditolak_otomatis' => true,
            ]);
            $segar->pesanan->notifikasi()->create([
                'judul' => 'Sparepart Tambahan Ditolak Otomatis',
                'jenis' => Notifikasi::JENIS_PERSETUJUAN_SPAREPART,
                'pesan' => "{$segar->sparepart?->nama} pada pesanan {$segar->pesanan->kode_pesanan} tidak dijawab sampai batas waktu, "
                    .'jadi tidak dipasang dan tidak ditagihkan.',
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return true;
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
     * Hitung ulang total_biaya pesanan dari seluruh rinciannya.
     *
     * Sengaja dihitung ulang dari sumbernya, bukan increment/decrement,
     * supaya nilainya tidak pernah melenceng bila ada operasi yang gagal
     * di tengah jalan.
     */
    public function hitungUlangTotal(Pesanan $pesanan): void
    {
        $total = (float) $pesanan->detailLayanan()->sum('subtotal')
            + (float) $pesanan->detailSparepart()->disetujui()->sum('subtotal');

        $pesanan->update(['total_biaya' => $total]);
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
