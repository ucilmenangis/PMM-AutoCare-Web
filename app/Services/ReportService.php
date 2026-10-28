<?php

namespace App\Services;

use App\Models\Pesanan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Perhitungan laporan owner: rekap transaksi, produktivitas, dan rasio
 * transaksi non-tunai. Dipakai bersama oleh API mobile dan halaman web.
 */
class ReportService
{
    /**
     * Ubah tanggal input menjadi rentang hari bisnis inklusif (WIB).
     *
     * Default: awal bulan berjalan sampai hari ini. Batas UTC dipakai
     * untuk query kolom timestamp yang disimpan dalam UTC.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable, start_utc: CarbonImmutable, end_utc: CarbonImmutable, timezone: string}
     */
    public function rentang(?string $mulai, ?string $selesai): array
    {
        $timezone = (string) config('app.business_timezone', 'Asia/Jakarta');
        $hariIni = CarbonImmutable::now($timezone)->startOfDay();

        $start = CarbonImmutable::parse($mulai ?: $hariIni->startOfMonth()->format('Y-m-d'), $timezone)->startOfDay();
        $end = CarbonImmutable::parse($selesai ?: $hariIni->format('Y-m-d'), $timezone)->endOfDay();

        return [
            'start' => $start,
            'end' => $end,
            'start_utc' => $start->utc(),
            'end_utc' => $end->utc(),
            'timezone' => $timezone,
        ];
    }

    /**
     * Rekap pesanan: jumlah per status dan pendapatan dari pesanan selesai.
     *
     * Pendapatan memakai total tersimpan, bukan hitung ulang dari master
     * harga, agar nota lama tidak berubah saat harga master diubah.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, start_utc: CarbonImmutable, end_utc: CarbonImmutable, timezone: string}  $rentang
     * @return array<string, mixed>
     */
    public function transaksi(array $rentang): array
    {
        $perStatus = Pesanan::query()
            ->whereBetween('waktu_pesan', [$rentang['start_utc'], $rentang['end_utc']])
            ->select('status')
            ->selectRaw('COUNT(*) AS jumlah, COALESCE(SUM(total_biaya), 0) AS nominal')
            ->groupBy('status')
            ->get();

        $jumlahStatus = array_fill_keys($this->statusPesanan(), 0);
        $totalPendapatan = 0.0;

        foreach ($perStatus as $baris) {
            $jumlahStatus[(string) $baris->status] = (int) $baris->jumlah;

            // Hanya servis selesai yang menghasilkan uang.
            if ((string) $baris->status === Pesanan::STATUS_SELESAI) {
                $totalPendapatan += (float) $baris->nominal;
            }
        }

        $harian = $this->kerangkaHarian($rentang['start'], $rentang['end'], fn (): array => [
            'pesanan' => 0,
            'pendapatan' => 0.0,
            'per_status' => array_fill_keys($this->statusPesanan(), 0),
        ]);

        $barisPesanan = Pesanan::query()
            ->whereBetween('waktu_pesan', [$rentang['start_utc'], $rentang['end_utc']])
            ->select(['status', 'waktu_pesan', 'total_biaya'])
            ->get();

        foreach ($barisPesanan as $baris) {
            $tanggal = $this->tanggalLokal($baris->waktu_pesan, $rentang['timezone']);

            if (! isset($harian[$tanggal])) {
                continue;
            }

            $harian[$tanggal]['pesanan']++;
            $harian[$tanggal]['per_status'][(string) $baris->status]++;

            if ((string) $baris->status === Pesanan::STATUS_SELESAI) {
                $harian[$tanggal]['pendapatan'] += (float) $baris->total_biaya;
            }
        }

        return [
            'periode' => $this->periode($rentang),
            'ringkasan' => [
                'total_pesanan' => array_sum($jumlahStatus),
                'total_pendapatan' => round($totalPendapatan, 2),
                'pesanan_per_status' => $jumlahStatus,
                'pesanan_selesai' => $jumlahStatus[Pesanan::STATUS_SELESAI] ?? 0,
                'pesanan_batal' => ($jumlahStatus[Pesanan::STATUS_DIBATALKAN] ?? 0)
                    + ($jumlahStatus[Pesanan::STATUS_DITOLAK] ?? 0),
            ],
            'harian' => $this->formatHarian($harian),
        ];
    }

    /**
     * Produktivitas: jumlah pengerjaan yang sudah punya waktu mulai.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, start_utc: CarbonImmutable, end_utc: CarbonImmutable, timezone: string}  $rentang
     * @return array<string, mixed>
     */
    public function produktivitas(array $rentang): array
    {
        $perStatus = DB::table('tb_pengerjaan')
            ->join('tb_pesanan', 'tb_pesanan.id_pesanan', '=', 'tb_pengerjaan.id_pesanan')
            ->whereNotNull('tb_pengerjaan.waktu_mulai')
            ->whereBetween('tb_pengerjaan.waktu_mulai', [$rentang['start_utc'], $rentang['end_utc']])
            ->select('tb_pesanan.status')
            ->selectRaw('COUNT(*) AS jumlah')
            ->groupBy('tb_pesanan.status')
            ->get();

        $jumlahStatus = array_fill_keys($this->statusPesanan(), 0);

        foreach ($perStatus as $baris) {
            $jumlahStatus[(string) $baris->status] = (int) $baris->jumlah;
        }

        $harian = $this->kerangkaHarian($rentang['start'], $rentang['end'], fn (): array => [
            'pengerjaan' => 0,
            'per_status' => array_fill_keys($this->statusPesanan(), 0),
        ]);

        $barisKerja = DB::table('tb_pengerjaan')
            ->join('tb_pesanan', 'tb_pesanan.id_pesanan', '=', 'tb_pengerjaan.id_pesanan')
            ->whereNotNull('tb_pengerjaan.waktu_mulai')
            ->whereBetween('tb_pengerjaan.waktu_mulai', [$rentang['start_utc'], $rentang['end_utc']])
            ->select(['tb_pengerjaan.waktu_mulai', 'tb_pesanan.status'])
            ->get();

        foreach ($barisKerja as $baris) {
            $tanggal = $this->tanggalLokal($baris->waktu_mulai, $rentang['timezone']);

            if (! isset($harian[$tanggal])) {
                continue;
            }

            $harian[$tanggal]['pengerjaan']++;
            $harian[$tanggal]['per_status'][(string) $baris->status]++;
        }

        return [
            'periode' => $this->periode($rentang),
            'ringkasan' => [
                'total_pengerjaan' => array_sum($jumlahStatus),
                'pengerjaan_selesai' => $jumlahStatus[Pesanan::STATUS_SELESAI] ?? 0,
                'pengerjaan_per_status' => $jumlahStatus,
            ],
            'harian' => $this->formatHarian($harian),
        ];
    }

    /**
     * Rasio transaksi non-tunai dari pembayaran berstatus lunas.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, start_utc: CarbonImmutable, end_utc: CarbonImmutable, timezone: string}  $rentang
     * @return array<string, mixed>
     */
    public function rasioNonTunai(array $rentang): array
    {
        $queryPembayaran = DB::table('tb_pembayaran')
            ->join('tb_metode_bayar', 'tb_metode_bayar.id_metode', '=', 'tb_pembayaran.id_metode')
            ->where('tb_pembayaran.status_bayar', 'lunas')
            ->whereNotNull('tb_pembayaran.waktu_bayar')
            ->whereBetween('tb_pembayaran.waktu_bayar', [$rentang['start_utc'], $rentang['end_utc']]);

        $perJenis = (clone $queryPembayaran)
            ->select('tb_metode_bayar.jenis AS jenis_bayar')
            ->selectRaw('COUNT(*) AS jumlah, COALESCE(SUM(tb_pembayaran.jumlah), 0) AS nominal')
            ->groupBy('tb_metode_bayar.jenis')
            ->get();

        $jumlahJenis = ['tunai' => 0, 'transfer' => 0];
        $nominalJenis = ['tunai' => 0.0, 'transfer' => 0.0];

        foreach ($perJenis as $baris) {
            $jenis = (string) $baris->jenis_bayar;
            $jumlahJenis[$jenis] = (int) $baris->jumlah;
            $nominalJenis[$jenis] = (float) $baris->nominal;
        }

        $totalTransaksi = array_sum($jumlahJenis);
        $transaksiNonTunai = $totalTransaksi - $jumlahJenis['tunai'];

        $harian = $this->kerangkaHarian($rentang['start'], $rentang['end'], fn (): array => [
            'transaksi' => 0,
            'nominal' => 0.0,
            'tunai' => 0,
            'non_tunai' => 0,
            'rasio_non_tunai' => 0.0,
        ]);

        $barisBayar = $queryPembayaran
            ->select(['tb_pembayaran.waktu_bayar', 'tb_pembayaran.jumlah', 'tb_metode_bayar.jenis AS jenis_bayar'])
            ->get();

        foreach ($barisBayar as $baris) {
            $tanggal = $this->tanggalLokal($baris->waktu_bayar, $rentang['timezone']);

            if (! isset($harian[$tanggal])) {
                continue;
            }

            $harian[$tanggal]['transaksi']++;
            $harian[$tanggal]['nominal'] += (float) $baris->jumlah;

            if ((string) $baris->jenis_bayar === 'tunai') {
                $harian[$tanggal]['tunai']++;
            } else {
                $harian[$tanggal]['non_tunai']++;
            }
        }

        foreach ($harian as &$baris) {
            $baris['rasio_non_tunai'] = $baris['transaksi'] === 0
                ? 0.0
                : round(($baris['non_tunai'] / $baris['transaksi']) * 100, 2);
        }
        unset($baris);

        return [
            'periode' => $this->periode($rentang),
            'ringkasan' => [
                'total_transaksi' => $totalTransaksi,
                'total_nominal' => round(array_sum($nominalJenis), 2),
                'transaksi_tunai' => $jumlahJenis['tunai'],
                'transaksi_non_tunai' => $transaksiNonTunai,
                'rasio_non_tunai' => $totalTransaksi === 0 ? 0.0 : round(($transaksiNonTunai / $totalTransaksi) * 100, 2),
                'nominal_per_jenis' => $nominalJenis,
            ],
            'harian' => $this->formatHarian($harian),
        ];
    }

    /**
     * @return list<string>
     */
    public function statusPesanan(): array
    {
        return [
            Pesanan::STATUS_MENUNGGU,
            Pesanan::STATUS_DITERIMA,
            Pesanan::STATUS_DITOLAK,
            Pesanan::STATUS_DIKERJAKAN,
            Pesanan::STATUS_SELESAI,
            Pesanan::STATUS_DIBATALKAN,
        ];
    }

    /**
     * @param  callable(): array<string, mixed>  $isi
     * @return array<string, array<string, mixed>>
     */
    private function kerangkaHarian(CarbonImmutable $mulai, CarbonImmutable $selesai, callable $isi): array
    {
        $harian = [];

        for ($hari = $mulai->startOfDay(); $hari->lte($selesai); $hari = $hari->addDay()) {
            $harian[$hari->toDateString()] = ['tanggal' => $hari->toDateString()] + $isi();
        }

        return $harian;
    }

    /**
     * @param  array<string, array<string, mixed>>  $harian
     * @return list<array<string, mixed>>
     */
    private function formatHarian(array $harian): array
    {
        foreach ($harian as &$baris) {
            foreach (['pendapatan', 'nominal'] as $kolom) {
                if (array_key_exists($kolom, $baris)) {
                    $baris[$kolom] = round((float) $baris[$kolom], 2);
                }
            }
        }
        unset($baris);

        return array_values($harian);
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, timezone: string}  $rentang
     * @return array{start: string, end: string, timezone: string}
     */
    private function periode(array $rentang): array
    {
        return [
            'start' => $rentang['start']->toDateString(),
            'end' => $rentang['end']->toDateString(),
            'timezone' => $rentang['timezone'],
        ];
    }

    private function tanggalLokal(mixed $waktu, string $timezone): string
    {
        return CarbonImmutable::parse((string) $waktu, 'UTC')->setTimezone($timezone)->toDateString();
    }
}
