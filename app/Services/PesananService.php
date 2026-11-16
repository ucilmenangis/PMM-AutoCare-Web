<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Pesanan;
use App\Models\RiwayatStatus;
use App\Support\WaktuBisnis;
use Illuminate\Support\Facades\DB;

/**
 * Perubahan status pesanan di luar alur terima/kerjakan/selesai: pembatalan pelanggan,
 * penolakan otomatis, dan penandaan kedatangan (tidak datang atau terlambat).
 */
class PesananService
{
    public function __construct(private BookingService $bookingService) {}

    public function tandaiDatang(Pesanan $pesanan, ?int $idUser): bool
    {
        return DB::transaction(function () use ($pesanan, $idUser): bool {
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();
            if ($segar->status !== Pesanan::STATUS_DITERIMA || $segar->datang_at !== null) {
                return false;
            }
            $segar->update(['datang_at' => now()]);
            $segar->riwayatStatus()->create([
                'status' => $segar->status,
                'jenis_peristiwa' => 'mobil_datang',
                'keterangan' => 'Mobil sudah datang di bengkel.',
                'diubah_oleh' => $idUser,
                'waktu' => now(),
            ]);

            return true;
        });
    }

    /**
     * Batalkan pesanan pelanggan selama masih `menunggu`; idempoten agar klik ganda tetap sukses.
     *
     * @throws ApiException
     */
    public function batalkan(Pesanan $pesanan, ?int $idUser = null): Pesanan
    {
        return DB::transaction(function () use ($pesanan, $idUser) {
            // Kunci baris agar dua permintaan batal tidak sama-sama mengembalikan kuota.
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();

            if ($segar->status === Pesanan::STATUS_DIBATALKAN) {
                return $segar;
            }

            if (in_array($segar->status, [Pesanan::STATUS_MENUNGGU, Pesanan::STATUS_DITERIMA], true) && $segar->batasBatal()?->isPast()) {
                throw new ApiException('Pembatalan hanya bisa sampai 2 jam sebelum jadwal. Hubungi bengkel.', 'BATAS_BATAL_LEWAT', 422, [
                    'kode' => 'BATAS_BATAL_LEWAT',
                    'batas_batal_at' => $segar->batasBatal()->copy()->utc()->toIso8601ZuluString(),
                ]);
            }

            if (! $segar->dapatDibatalkan()) {
                throw ApiException::pesananTidakDapatDibatalkan($segar->status);
            }

            $segar->update(['status' => Pesanan::STATUS_DIBATALKAN]);
            $segar->pengerjaan()->whereNull('waktu_mulai')->delete();

            // Kembalikan kuota slot bila pesanan ini memakai slot.
            if ($segar->id_slot !== null) {
                $slot = $segar->slot()->lockForUpdate()->first();

                if ($slot !== null && $slot->terisi > 0) {
                    $slot->decrement('terisi');
                }
            }

            $this->bookingService->catatRiwayat(
                $segar,
                Pesanan::STATUS_DIBATALKAN,
                $idUser,
                'Pesanan dibatalkan oleh pelanggan.',
            );

            return $segar->load(['slot', 'detailLayanan.layanan']);
        });
    }

    public const ALASAN_KEDALUWARSA = 'Kedaluwarsa: pesanan tidak diproses hingga jadwal servis berakhir.';

    /**
     * Tolak otomatis pesanan `menunggu` yang jendela slotnya berakhir; status `ditolak`
     * dipilih karena pembatalan berarti keputusan pelanggan, dan riwayat dicatat tanpa aktor.
     *
     * @return bool true bila pesanan benar-benar ditolak pada panggilan ini
     */
    public function tolakKedaluwarsa(Pesanan $pesanan): bool
    {
        return DB::transaction(function () use ($pesanan) {
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();

            if ($segar->status !== Pesanan::STATUS_MENUNGGU || ! $segar->slotSudahBerakhir()) {
                return false;
            }

            $segar->update([
                'status' => Pesanan::STATUS_DITOLAK,
                'alasan_tolak' => self::ALASAN_KEDALUWARSA,
            ]);

            $slot = $segar->slot()->lockForUpdate()->first();

            if ($slot !== null && $slot->terisi > 0) {
                $slot->decrement('terisi');
            }

            $this->bookingService->catatRiwayat($segar, Pesanan::STATUS_DITOLAK, null, self::ALASAN_KEDALUWARSA);

            $segar->notifikasi()->create([
                'judul' => 'Pesanan Kedaluwarsa',
                'pesan' => "Pesanan {$segar->kode_pesanan} tidak sempat diproses hingga jadwal servis berakhir. "
                    .'Silakan buat pesanan baru untuk jadwal lain.',
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return true;
        });
    }

    /**
     * Pelanggan tidak datang: pesanan dibatalkan, kuota slot kembali,
     * dan mekanik yang belum mulai dibebaskan.
     *
     * @return bool false bila status sudah berubah lebih dulu (klik ganda)
     */
    public function tandaiTidakDatang(Pesanan $pesanan, ?int $idUser): bool
    {
        return DB::transaction(function () use ($pesanan, $idUser) {
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();

            if ($segar->datang_at !== null || ! $segar->bolehTandaiKedatangan()) {
                return false;
            }
            $sudahDiblokir = $segar->pelanggan->diblokirSampai() !== null;

            $segar->update(['status' => Pesanan::STATUS_DIBATALKAN, 'tidak_datang_at' => now()]);
            $this->lepasSlot($segar);
            $segar->pengerjaan()->whereNull('waktu_mulai')->delete();

            $jadwal = $segar->batasTerlambat() === null ? '' : ' pada jadwal '.$this->teksJadwal($segar);
            $segar->riwayatStatus()->create([
                'status' => Pesanan::STATUS_DIBATALKAN,
                'jenis_peristiwa' => 'tidak_datang',
                'diubah_oleh' => $idUser,
                'keterangan' => "Dibatalkan bengkel karena pelanggan tidak datang{$jadwal}.",
                'waktu' => now(),
            ]);

            $segar->notifikasi()->create([
                'judul' => 'Pesanan Hangus',
                'pesan' => "Pesanan {$segar->kode_pesanan} dibatalkan karena Anda tidak datang{$jadwal}. "
                    .'Silakan buat pesanan baru bila masih ingin servis.',
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            if (! $sudahDiblokir && $segar->pelanggan->diblokirSampai() !== null) {
                $segar->notifikasi()->create([
                    'judul' => 'Booking Diblokir',
                    'pesan' => 'Booking diblokir sementara karena tidak datang.',
                    'waktu_kirim' => now(),
                    'dibaca' => false,
                ]);
            }

            return true;
        });
    }

    /**
     * Pelanggan terlambat: slot dilepas (kuota kembali) dan pesanan dilayani
     * sebagai walk-in tanpa mengubah tim mekanik.
     *
     * @return bool false bila pesanan sudah tidak diterima, tanpa slot, atau belum lewat toleransi
     */
    public function jadikanWalkIn(Pesanan $pesanan, int $idUser): bool
    {
        return DB::transaction(function () use ($pesanan, $idUser) {
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();

            if ($segar->id_slot === null || ! $segar->bolehTandaiKedatangan()) {
                return false;
            }

            $idSlotLama = $segar->id_slot;
            $jadwal = $this->teksJadwal($segar);
            $this->lepasSlot($segar);
            $segar->update(['id_slot' => null, 'datang_at' => now()]);

            $segar->riwayatStatus()->create([
                'status' => $segar->status,
                'jenis_peristiwa' => RiwayatStatus::PERISTIWA_PESANAN_DIUBAH,
                'keterangan' => "Pelanggan datang terlambat dari jadwal {$jadwal}, dilayani sebagai antrean langsung.",
                'metadata' => ['id_slot_lama' => $idSlotLama],
                'diubah_oleh' => $idUser,
                'waktu' => now(),
            ]);

            $segar->notifikasi()->create([
                'judul' => 'Dilayani sebagai Antrean Langsung',
                'pesan' => "Anda datang setelah jadwal {$jadwal}. Pesanan {$segar->kode_pesanan} tetap dilayani "
                    .'sebagai antrean langsung, waktu tunggu bisa lebih lama.',
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return true;
        });
    }

    public const ALASAN_ESTIMASI_DITOLAK = 'Semua estimasi ditolak pelanggan, pesanan dibatalkan sistem. Mobil Anda bisa diambil di bengkel.';

    /**
     * Batalkan pesanan diterima yang estimasinya habis: semua ditolak pelanggan
     * atau tidak dijawab sampai batas. Pesanan kosong tanpa estimasi dibiarkan.
     */
    public function batalkanBilaSemuaEstimasiDitolak(Pesanan $pesanan, ?int $idUser = null): bool
    {
        return DB::transaction(function () use ($pesanan, $idUser) {
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();

            if ($segar->status !== Pesanan::STATUS_DITERIMA) {
                return false;
            }

            $adaDisetujui = $segar->detailLayanan()->disetujui()->exists()
                || $segar->detailSparepart()->disetujui()->exists();
            $adaMenunggu = $segar->detailLayanan()->menunggu()->exists()
                || $segar->detailSparepart()->menunggu()->exists();
            $adaEstimasi = $segar->detailLayanan()->estimasi()->exists()
                || $segar->detailSparepart()->estimasi()->exists();

            if ($adaDisetujui || $adaMenunggu || ! $adaEstimasi) {
                return false;
            }

            $keterangan = $this->keteranganEstimasiDitolak($segar);

            $segar->update([
                'status' => Pesanan::STATUS_DIBATALKAN,
                'alasan_tolak' => $keterangan,
            ]);
            $this->lepasSlot($segar);
            $segar->pengerjaan()->whereNull('waktu_mulai')->delete();

            $this->bookingService->catatRiwayat($segar, Pesanan::STATUS_DIBATALKAN, $idUser, $keterangan);

            $segar->notifikasi()->create([
                'judul' => 'Pesanan Dibatalkan',
                'pesan' => "Pesanan {$segar->kode_pesanan} dibatalkan. {$keterangan}",
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return true;
        });
    }

    private function keteranganEstimasiDitolak(Pesanan $pesanan): string
    {
        $otomatis = $pesanan->detailLayanan()->estimasi()->where('ditolak_otomatis', true)
            ->orderByDesc('batas_jawab_at')->first()
            ?? $pesanan->detailSparepart()->estimasi()->where('ditolak_otomatis', true)
                ->orderByDesc('batas_jawab_at')->first();

        if ($otomatis?->batas_jawab_at === null) {
            return self::ALASAN_ESTIMASI_DITOLAK;
        }

        return 'Estimasi tidak dijawab sampai '
            .WaktuBisnis::tampil($otomatis->batas_jawab_at)->format('H:i')
            .' WIB, dibatalkan sistem. Mobil Anda bisa diambil di bengkel.';
    }

    private function lepasSlot(Pesanan $pesanan): void
    {
        $slot = $pesanan->slot()->lockForUpdate()->first();

        if ($slot !== null && $slot->terisi > 0) {
            $slot->decrement('terisi');
        }
    }

    /** Contoh: "2 Nov 2026, 08:30". */
    private function teksJadwal(Pesanan $pesanan): string
    {
        $slot = $pesanan->slot;

        return WaktuBisnis::gabung($slot->tanggal, $slot->jam_mulai)->translatedFormat('j M Y, H:i');
    }
}
