<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\DetailLayanan;
use App\Models\DetailSparepart;
use App\Models\Notifikasi;
use App\Models\Pesanan;
use App\Support\WaktuBisnis;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Persetujuan pelanggan untuk jasa dan sparepart yang ditambah saat pesanan
 * dikerjakan: batas jawab, keputusan, pengingat, dan tolak otomatis.
 */
class PersetujuanTambahanService
{
    public function __construct(private PesananService $pesananService) {}

    /** Batas jawab hanya untuk estimasi awal (24 jam); tambahan saat dikerjakan tidak punya batas. */
    public function batasJawabBaru(string $jenis = DetailSparepart::JENIS_TAMBAHAN): ?\DateTimeInterface
    {
        return $jenis === DetailSparepart::JENIS_ESTIMASI
            ? now()->addMinutes((int) config('app.persetujuan_estimasi_menit'))
            : null;
    }

    /** Item yang dicatat saat diterima dianggap estimasi awal, selain itu tambahan. */
    public function jenisUntukStatus(Pesanan $pesanan): string
    {
        return $pesanan->status === Pesanan::STATUS_DITERIMA
            ? DetailSparepart::JENIS_ESTIMASI
            : DetailSparepart::JENIS_TAMBAHAN;
    }

    /** Beri tahu pelanggan ada jasa atau sparepart tambahan yang perlu dijawab. */
    public function kabariDitambah(Pesanan $pesanan, DetailLayanan|DetailSparepart $detail, string $uraian): void
    {
        $label = $this->label($detail);
        $nominal = 'Rp '.number_format((float) $detail->subtotal, 0, ',', '.');
        $pesan = $detail->estimasiAwal()
            ? "Bengkel menambahkan {$uraian} senilai {$nominal} sebagai estimasi awal pada pesanan {$pesanan->kode_pesanan}. "
                .'Jawab sebelum '.WaktuBisnis::tampil($detail->batas_jawab_at)->translatedFormat('j M Y, H:i').' WIB, setelah itu pesanan dibatalkan otomatis.'
            : "Bengkel menambahkan {$uraian} senilai {$nominal} pada pesanan {$pesanan->kode_pesanan}. "
                .'Pekerjaan ini menunggu jawaban Anda.';

        $pesanan->notifikasi()->create([
            'judul' => $detail->estimasiAwal() ? "Persetujuan Estimasi {$label}" : "Persetujuan {$label} Tambahan",
            'jenis' => $this->jenisNotifikasi($detail),
            'pesan' => $pesan,
            'waktu_kirim' => now(),
            'dibaca' => false,
        ]);
    }

    /**
     * Keputusan pelanggan. `$sebelumDisetujui` dijalankan di dalam transaksi
     * sebelum status berubah, misalnya untuk mengurangi stok sparepart.
     *
     * @param  HasMany<DetailLayanan|DetailSparepart, Pesanan>  $baris
     *
     * @throws ApiException bila baris tidak ada, sudah diputuskan, atau lewat batas
     */
    public function putuskan(Pesanan $pesanan, HasMany $baris, int $idDetail, bool $setuju, string $label, ?string $alasanPelanggan = null, ?callable $sebelumDisetujui = null, bool $dicatatAdmin = false): Model
    {
        // Jawaban terlambat: langsung ditolak otomatis, tidak menunggu putaran scheduler.
        $terlambat = (clone $baris)->whereKey($idDetail)->first();
        if ($terlambat !== null && $this->tolakOtomatis($terlambat)) {
            throw $this->kedaluwarsa(strtolower($label).' ini otomatis ditolak. Hubungi bengkel bila tetap ingin dikerjakan.');
        }

        return DB::transaction(function () use ($pesanan, $baris, $idDetail, $setuju, $label, $alasanPelanggan, $sebelumDisetujui, $dicatatAdmin) {
            $detail = (clone $baris)->whereKey($idDetail)->lockForUpdate()->first();

            if ($detail === null) {
                throw new ApiException("{$label} tidak ditemukan pada pesanan ini.", 'NOT_FOUND', 404, ['kode' => 'NOT_FOUND']);
            }

            if (! $detail->menungguPersetujuan()) {
                throw new ApiException(
                    "{$label} ini sudah {$detail->status_persetujuan} dan tidak dapat diubah lagi.",
                    'PERSETUJUAN_SUDAH_DIPUTUSKAN',
                    422,
                    ['kode' => 'PERSETUJUAN_SUDAH_DIPUTUSKAN', 'status_persetujuan' => $detail->status_persetujuan],
                );
            }

            // Batas waktu lewat di antara pengecekan di atas dan kunci baris ini.
            if ($detail->lewatBatasJawab()) {
                throw $this->kedaluwarsa('Muat ulang pesanan.');
            }

            if ($setuju && $sebelumDisetujui !== null) {
                $sebelumDisetujui($detail);
            }

            $detail->update([
                'status_persetujuan' => $setuju ? DetailSparepart::PERSETUJUAN_DISETUJUI : DetailSparepart::PERSETUJUAN_DITOLAK,
                'alasan_pelanggan' => $setuju ? null : $alasanPelanggan,
                'diputuskan_at' => now(),
                'dicatat_admin' => $dicatatAdmin,
            ]);

            if ($dicatatAdmin) {
                $pesanan->notifikasi()->create([
                    'judul' => 'Persetujuan Dicatat Bengkel',
                    'jenis' => $this->jenisNotifikasi($detail),
                    'pesan' => "Bengkel mencatat jawaban Anda lewat telepon: {$detail->namaItem()} "
                        .($setuju ? 'disetujui.' : 'ditolak.'),
                    'waktu_kirim' => now(),
                    'dibaca' => false,
                ]);
            }

            $this->hitungUlangTotal($pesanan);
            $this->pesananService->batalkanBilaSemuaEstimasiDitolak($pesanan);

            return $detail;
        });
    }

    /** Kirim satu pengingat untuk baris yang belum dijawab. Idempoten lewat `diingatkan_at`. */
    public function ingatkan(DetailLayanan|DetailSparepart $detail): bool
    {
        return DB::transaction(function () use ($detail) {
            $segar = $detail::query()->with('pesanan')->whereKey($detail->getKey())->lockForUpdate()->first();

            if ($segar === null || ! $segar->menungguPersetujuan() || $segar->diingatkan_at !== null) {
                return false;
            }

            $statusPesanan = $segar->pesanan->status;
            if (! in_array($statusPesanan, [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN], true)) {
                return false;
            }

            $segar->update(['diingatkan_at' => now()]);
            $label = $this->label($segar);
            $batas = $segar->estimasiAwal() ? WaktuBisnis::tampil($segar->batas_jawab_at) : null;

            $segar->pesanan->notifikasi()->create([
                'judul' => $segar->estimasiAwal() ? "Pengingat Persetujuan Estimasi {$label}" : "Pengingat Persetujuan {$label}",
                'jenis' => $this->jenisNotifikasi($segar),
                'pesan' => $segar->estimasiAwal()
                    ? "{$segar->namaItem()} pada pesanan {$segar->pesanan->kode_pesanan} masih menunggu jawaban Anda. "
                        .'Pesanan dibatalkan otomatis pukul '.$batas->format('H:i').' WIB.'
                    : "{$segar->namaItem()} pada pesanan {$segar->pesanan->kode_pesanan} masih menunggu jawaban Anda.",
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return true;
        });
    }

    /** Tolak otomatis baris yang melewati batas jawab. Stok dan total tidak berubah. */
    public function tolakOtomatis(DetailLayanan|DetailSparepart $detail): bool
    {
        return DB::transaction(function () use ($detail) {
            $segar = $detail::query()->with('pesanan')->whereKey($detail->getKey())->lockForUpdate()->first();

            if ($segar === null || ! $segar->menungguPersetujuan() || ! $segar->lewatBatasJawab()) {
                return false;
            }

            $statusPesanan = $segar->pesanan->status;
            if (! in_array($statusPesanan, [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN], true)) {
                return false;
            }

            $segar->update([
                'status_persetujuan' => DetailSparepart::PERSETUJUAN_DITOLAK,
                'diputuskan_at' => now(),
                'ditolak_otomatis' => true,
            ]);

            // Bila ini estimasi terakhir, pesanan dibatalkan dan notifikasinya sudah mewakili.
            if ($this->pesananService->batalkanBilaSemuaEstimasiDitolak($segar->pesanan)) {
                return true;
            }

            $label = $this->label($segar);

            $segar->pesanan->notifikasi()->create([
                'judul' => $segar->estimasiAwal()
                    ? "Estimasi Awal {$label} Ditolak Otomatis"
                    : "{$label} Tambahan Ditolak Otomatis",
                'jenis' => $this->jenisNotifikasi($segar),
                'pesan' => "{$segar->namaItem()} pada pesanan {$segar->pesanan->kode_pesanan} tidak dijawab sampai batas waktu, "
                    .'jadi tidak dikerjakan dan tidak ditagihkan.',
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return true;
        });
    }

    /** Jumlah jasa dan sparepart yang masih menunggu jawaban pelanggan. */
    public function jumlahMenunggu(Pesanan $pesanan): int
    {
        return $pesanan->detailLayanan()->menunggu()->count() + $pesanan->detailSparepart()->menunggu()->count();
    }

    /** Minimal satu item disetujui agar mekanik punya pekerjaan yang jelas. */
    public function adaDisetujui(Pesanan $pesanan): bool
    {
        return $pesanan->detailLayanan()->disetujui()->exists()
            || $pesanan->detailSparepart()->disetujui()->exists();
    }

    /**
     * Hitung ulang total_biaya dari rincian yang disetujui, bukan increment/decrement,
     * agar tidak melenceng bila ada operasi yang gagal di tengah jalan.
     */
    public function hitungUlangTotal(Pesanan $pesanan): void
    {
        $total = (float) $pesanan->detailLayanan()->disetujui()->sum('subtotal')
            + (float) $pesanan->detailSparepart()->disetujui()->sum('subtotal')
            + (float) $pesanan->denda_inap;

        $pesanan->update(['total_biaya' => $total]);
    }

    private function label(DetailLayanan|DetailSparepart $detail): string
    {
        return $detail instanceof DetailLayanan ? 'Jasa' : 'Sparepart';
    }

    private function jenisNotifikasi(DetailLayanan|DetailSparepart $detail): string
    {
        return $detail instanceof DetailLayanan ? Notifikasi::JENIS_PERSETUJUAN_JASA : Notifikasi::JENIS_PERSETUJUAN_SPAREPART;
    }

    private function kedaluwarsa(string $lanjutan): ApiException
    {
        return new ApiException(
            "Batas waktu persetujuan sudah lewat, {$lanjutan}",
            'PERSETUJUAN_KEDALUWARSA',
            422,
            ['kode' => 'PERSETUJUAN_KEDALUWARSA'],
        );
    }
}
