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
    /** Batas jawab untuk baris yang baru ditambah saat dikerjakan. */
    public function batasJawabBaru(): \DateTimeInterface
    {
        return now()->addMinutes(config('app.persetujuan_batas_menit'));
    }

    /** Beri tahu pelanggan ada jasa atau sparepart tambahan yang perlu dijawab. */
    public function kabariDitambah(Pesanan $pesanan, DetailLayanan|DetailSparepart $detail, string $uraian): void
    {
        $label = $this->label($detail);

        $pesanan->notifikasi()->create([
            'judul' => "Persetujuan {$label} Tambahan",
            'jenis' => $this->jenisNotifikasi($detail),
            'pesan' => "Bengkel menambahkan {$uraian} senilai Rp ".number_format((float) $detail->subtotal, 0, ',', '.')
                ." pada pesanan {$pesanan->kode_pesanan}. Jawab sebelum pukul "
                .WaktuBisnis::tampil($detail->batas_jawab_at)->format('H:i').' WIB, setelah itu otomatis ditolak.',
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
    public function putuskan(Pesanan $pesanan, HasMany $baris, int $idDetail, bool $setuju, string $label, ?callable $sebelumDisetujui = null): Model
    {
        // Jawaban terlambat: langsung ditolak otomatis, tidak menunggu putaran scheduler.
        $terlambat = (clone $baris)->whereKey($idDetail)->first();
        if ($terlambat !== null && $this->tolakOtomatis($terlambat)) {
            throw $this->kedaluwarsa(strtolower($label).' ini otomatis ditolak. Hubungi bengkel bila tetap ingin dikerjakan.');
        }

        return DB::transaction(function () use ($pesanan, $baris, $idDetail, $setuju, $label, $sebelumDisetujui) {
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
                'diputuskan_at' => now(),
            ]);

            $this->hitungUlangTotal($pesanan);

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

            $segar->update(['diingatkan_at' => now()]);
            $segar->pesanan->notifikasi()->create([
                'judul' => 'Pengingat Persetujuan '.$this->label($segar),
                'jenis' => $this->jenisNotifikasi($segar),
                'pesan' => "{$segar->namaItem()} pada pesanan {$segar->pesanan->kode_pesanan} masih menunggu jawaban Anda. "
                    .'Otomatis ditolak pukul '.WaktuBisnis::tampil($segar->batas_jawab_at)->format('H:i').' WIB.',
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

            $segar->update([
                'status_persetujuan' => DetailSparepart::PERSETUJUAN_DITOLAK,
                'diputuskan_at' => now(),
                'ditolak_otomatis' => true,
            ]);
            $segar->pesanan->notifikasi()->create([
                'judul' => $this->label($segar).' Tambahan Ditolak Otomatis',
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

    /**
     * Hitung ulang total_biaya dari rincian yang disetujui, bukan increment/decrement,
     * agar tidak melenceng bila ada operasi yang gagal di tengah jalan.
     */
    public function hitungUlangTotal(Pesanan $pesanan): void
    {
        $total = (float) $pesanan->detailLayanan()->disetujui()->sum('subtotal')
            + (float) $pesanan->detailSparepart()->disetujui()->sum('subtotal');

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
