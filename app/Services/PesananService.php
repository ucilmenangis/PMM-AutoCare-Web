<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Pesanan;
use App\Models\RiwayatStatus;
use App\Support\WaktuBisnis;
use Illuminate\Support\Facades\DB;

/**
 * Perubahan status pesanan di luar alur terima/kerjakan/selesai: pembatalan
 * oleh pelanggan, penolakan otomatis, dan kedatangan pelanggan (tidak datang
 * atau terlambat) yang ditandai admin.
 */
class PesananService
{
    public function __construct(private BookingService $bookingService) {}

    /**
     * Batalkan pesanan milik pelanggan.
     *
     * Hanya diizinkan selama status masih `menunggu` (sebelum admin menerima).
     * Bersifat idempoten: memanggil ulang pesanan yang sudah `dibatalkan`
     * tetap mengembalikan sukses, sehingga klik ganda di app tidak error.
     *
     * @throws ApiException
     */
    public function batalkan(Pesanan $pesanan, ?int $idUser = null): Pesanan
    {
        return DB::transaction(function () use ($pesanan, $idUser) {
            // Kunci baris agar dua permintaan batal bersamaan tidak
            // sama-sama mengembalikan kuota slot.
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();

            if ($segar->status === Pesanan::STATUS_DIBATALKAN) {
                return $segar;
            }

            if (! $segar->dapatDibatalkan()) {
                throw ApiException::pesananTidakDapatDibatalkan($segar->status);
            }

            $segar->update(['status' => Pesanan::STATUS_DIBATALKAN]);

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
     * Tolak otomatis pesanan `menunggu` yang jendela slotnya sudah berakhir.
     *
     * Status `ditolak` dipilih (bukan `dibatalkan`) karena pembatalan berarti
     * keputusan pelanggan, dan aplikasi mobile sudah menampilkan alasan
     * penolakan. Riwayat dicatat tanpa aktor karena ini tindakan sistem.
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
     * Pelanggan tidak datang pada jadwal pesanan yang sudah diterima: pesanan
     * dibatalkan, kuota slot kembali, dan mekanik yang belum mulai dibebaskan.
     *
     * @return bool false bila status sudah berubah lebih dulu (klik ganda)
     */
    public function tandaiTidakDatang(Pesanan $pesanan, int $idUser): bool
    {
        return DB::transaction(function () use ($pesanan, $idUser) {
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();

            if (! $segar->bolehTandaiKedatangan()) {
                return false;
            }

            $segar->update(['status' => Pesanan::STATUS_DIBATALKAN]);
            $this->lepasSlot($segar);
            $segar->pengerjaan()->whereNull('waktu_mulai')->delete();

            $jadwal = $segar->batasTerlambat() === null ? '' : ' pada jadwal '.$this->teksJadwal($segar);
            $this->bookingService->catatRiwayat(
                $segar,
                Pesanan::STATUS_DIBATALKAN,
                $idUser,
                "Dibatalkan bengkel karena pelanggan tidak datang{$jadwal}.",
            );

            $segar->notifikasi()->create([
                'judul' => 'Pesanan Dibatalkan',
                'pesan' => "Pesanan {$segar->kode_pesanan} dibatalkan karena Anda tidak datang{$jadwal}. "
                    .'Silakan buat pesanan baru bila masih ingin servis.',
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return true;
        });
    }

    /**
     * Pelanggan datang terlambat: slot dilepas (kuota kembali) dan pesanan
     * dilayani sebagai antrean langsung (walk-in) tanpa mengubah tim mekanik.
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
            $segar->update(['id_slot' => null]);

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
