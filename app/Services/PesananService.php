<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Pesanan;
use Illuminate\Support\Facades\DB;

/**
 * Perubahan status pesanan yang dipicu pelanggan dari aplikasi mobile.
 *
 * Perubahan status oleh admin (terima/tolak/tugaskan mekanik/selesai)
 * akan ditambahkan pada fase website dan tetap memakai BookingService::catatRiwayat().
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
}
