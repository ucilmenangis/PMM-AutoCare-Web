<?php

namespace App\Support;

use App\Models\Pesanan;
use App\Models\RiwayatStatus;
use Illuminate\Support\Collection;

/**
 * Enam langkah pesanan untuk panel admin, sama dengan pelacak di aplikasi:
 * jam tiap langkah dari perubahan status pertama, ditolak/dibatalkan berhenti
 * setelah langkah terakhir yang dicapai.
 */
class PelacakPesanan
{
    private const LABEL = ['Dipesan', 'Diterima', 'Dikerjakan', 'Siap Dicek', 'Selesai', 'Lunas'];

    private const URUTAN = [
        Pesanan::STATUS_MENUNGGU,
        Pesanan::STATUS_DITERIMA,
        Pesanan::STATUS_DIKERJAKAN,
        Pesanan::STATUS_SIAP_DICEK,
        Pesanan::STATUS_SELESAI,
    ];

    /**
     * @return array{langkah: list<array{label: string, keadaan: string, waktu: ?string}>, keterangan: string, nada: string}
     */
    public static function susun(Pesanan $pesanan): array
    {
        $perubahan = $pesanan->riwayatStatus
            ->whereIn('jenis_peristiwa', [
                RiwayatStatus::PERISTIWA_STATUS,
                RiwayatStatus::PERISTIWA_TES_AKHIR,
                RiwayatStatus::PERISTIWA_BERHENTI,
                'tidak_datang',
                'servis_ulang',
            ])
            ->values();
        $waktu = fn (string $status): ?string => self::format($perubahan->firstWhere('status', $status)?->waktu);

        if (in_array($pesanan->status, [Pesanan::STATUS_DITOLAK, Pesanan::STATUS_DIBATALKAN], true)) {
            return self::berhenti($pesanan->status, $perubahan, $waktu);
        }

        $lunas = (bool) $pesanan->pembayaran?->sudahLunas();
        $sekarang = $lunas ? count(self::LABEL) : max(0, (int) array_search($pesanan->status, self::URUTAN, true));
        $langkah = [];

        foreach (self::LABEL as $i => $label) {
            if ($i === 4 && $pesanan->selesai_dengan_catatan) {
                $label = 'Selesai dengan Catatan';
            }
            $langkah[] = [
                'label' => $label,
                'keadaan' => $i < $sekarang ? 'selesai' : ($i === $sekarang ? 'sekarang' : 'belum'),
                'waktu' => $i === 5
                    ? ($lunas ? self::format($pesanan->pembayaran->waktu_bayar) : null)
                    : ($i <= $sekarang ? $waktu(self::URUTAN[$i]) : null),
            ];
        }

        [$keterangan, $nada] = self::keterangan($pesanan, $lunas);

        return ['langkah' => $langkah, 'keterangan' => $keterangan, 'nada' => $nada];
    }

    /**
     * @param  Collection<int, RiwayatStatus>  $perubahan
     * @return array{langkah: list<array{label: string, keadaan: string, waktu: ?string}>, keterangan: string, nada: string}
     */
    private static function berhenti(string $status, Collection $perubahan, callable $waktu): array
    {
        $dicapai = $perubahan
            ->map(fn (RiwayatStatus $r): int => (int) array_search($r->status, self::URUTAN, true))
            ->max() ?? 0;
        $henti = $dicapai + 1;
        $label = $status === Pesanan::STATUS_DITOLAK ? 'Ditolak' : 'Dibatalkan';
        $langkah = [];

        foreach (self::LABEL as $i => $nama) {
            $langkah[] = match (true) {
                $i < $henti => ['label' => $nama, 'keadaan' => 'selesai', 'waktu' => $waktu(self::URUTAN[$i])],
                $i === $henti => ['label' => $label, 'keadaan' => 'berhenti', 'waktu' => $waktu($status)],
                default => ['label' => $nama, 'keadaan' => 'belum', 'waktu' => null],
            };
        }

        $alasan = trim((string) $perubahan->where('status', $status)->last()?->keterangan);

        return [
            'langkah' => $langkah,
            'keterangan' => $alasan !== '' ? $alasan : 'Pesanan '.mb_strtolower($label).'.',
            'nada' => 'gagal',
        ];
    }

    /** @return array{0: string, 1: string} */
    private static function keterangan(Pesanan $pesanan, bool $lunas): array
    {
        if ($pesanan->status === Pesanan::STATUS_MENUNGGU) {
            return ['Menunggu verifikasi. Terima atau tolak lewat Proses Pesanan.', 'menunggu'];
        }

        if ($pesanan->status === Pesanan::STATUS_DITERIMA) {
            $mulai = $pesanan->waktuMulaiSlot();

            return $mulai === null
                ? ['Antrean langsung: pelanggan dilayani tanpa slot.', 'proses']
                : ['Pelanggan dijadwalkan datang '.$mulai->translatedFormat('l, d M Y, H:i').' WIB.', 'proses'];
        }

        if ($pesanan->status === Pesanan::STATUS_DIKERJAKAN) {
            $menunggu = $pesanan->detailLayanan->filter->menungguPersetujuan()
                ->concat($pesanan->detailSparepart->filter->menungguPersetujuan());

            if ($menunggu->isEmpty()) {
                return ['Sedang dikerjakan.', 'proses'];
            }

            $batas = WaktuBisnis::tampil($menunggu->min('batas_jawab_at'))->format('H:i');

            return [
                'Menunggu persetujuan pelanggan: '.$menunggu->map->namaItem()->join(', ').", batas jawab {$batas} WIB.",
                'menunggu',
            ];
        }

        if ($pesanan->status === Pesanan::STATUS_SIAP_DICEK) {
            return ['Mobil siap dicek pelanggan.', 'proses'];
        }

        if ($pesanan->selesai_dengan_catatan) {
            return [
                'Selesai dengan Catatan: '.$pesanan->catatan_selesai.($lunas ? ' Lunas.' : ' Belum dibayar.'),
                'catatan',
            ];
        }

        if ($lunas) {
            $bayar = $pesanan->pembayaran;

            return [
                'Lunas · '.($bayar->metode?->nama_metode ?? 'Metode tidak diketahui')
                    .' · Rp '.number_format((float) $bayar->jumlah, 0, ',', '.').'.',
                'berhasil',
            ];
        }

        return ['Belum dibayar. Catat pembayaran setelah pelanggan membayar di kasir.', 'menunggu'];
    }

    private static function format(mixed $waktu): ?string
    {
        return $waktu === null ? null : WaktuBisnis::tampil($waktu)->translatedFormat('d M, H:i');
    }
}
