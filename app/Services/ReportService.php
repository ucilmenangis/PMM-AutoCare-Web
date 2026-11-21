<?php

namespace App\Services;

use App\Models\Pembayaran;
use App\Models\Pesanan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Perhitungan laporan owner: rekap transaksi, produktivitas, dan rasio non-tunai;
 * dipakai bersama oleh API mobile dan halaman web.
 */
class ReportService
{
    public const RENTANG_MAKS_HARI = 366;

    /**
     * Ubah tanggal input jadi rentang hari bisnis inklusif (WIB); batas UTC dipakai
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
     * Aturan rentang yang sama untuk API dan halaman web: tidak boleh di masa
     * depan dan paling panjang 366 hari kalender (inklusif).
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, timezone: string}  $rentang
     * @return array<'start'|'end', string> pesan per kolom; kosong bila valid
     */
    public function masalahRentang(array $rentang): array
    {
        $hariIni = CarbonImmutable::now($rentang['timezone'])->startOfDay();
        $mulai = $rentang['start'];
        // `end` digeser ke 23:59:59; bandingkan per tanggal supaya 366 hari tidak terhitung 366,99.
        $akhir = $rentang['end']->startOfDay();
        $masalah = [];

        if ($mulai->isAfter($hariIni)) {
            $masalah['start'] = 'Tanggal mulai laporan tidak boleh di masa depan.';
        }

        if ($akhir->isAfter($hariIni)) {
            $masalah['end'] = 'Tanggal akhir laporan tidak boleh di masa depan.';
        } elseif ($mulai->isAfter($akhir)) {
            $masalah['end'] = 'Tanggal akhir laporan harus sama atau setelah tanggal mulai efektif.';
        } elseif ((int) $mulai->diffInDays($akhir) + 1 > self::RENTANG_MAKS_HARI) {
            $masalah['end'] = 'Rentang laporan maksimal '.self::RENTANG_MAKS_HARI.' hari.';
        }

        return $masalah;
    }

    /**
     * Rekap transaksi: pesanan per status dari tanggal pesan, pendapatan dari pembayaran
     * lunas menurut tanggal bayar, jadi pesanan selesai yang belum dibayar bukan pendapatan.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, start_utc: CarbonImmutable, end_utc: CarbonImmutable, timezone: string}  $rentang
     * @return array<string, mixed>
     */
    public function transaksi(array $rentang): array
    {
        $harian = $this->kerangkaHarian($rentang['start'], $rentang['end'], fn (): array => [
            'pesanan' => 0,
            'pendapatan' => 0.0,
            'per_status' => array_fill_keys($this->statusPesanan(), 0),
        ]);
        $jumlahStatus = array_fill_keys($this->statusPesanan(), 0);

        $barisPesanan = Pesanan::query()
            ->whereBetween('waktu_pesan', [$rentang['start_utc'], $rentang['end_utc']])
            ->get(['status', 'waktu_pesan', 'selesai_dengan_catatan', 'id_pesanan_asal', 'bukan_garansi']);
        $selesaiDenganCatatan = 0;
        $jumlahGaransi = 0;
        $jumlahBukanGaransi = 0;

        foreach ($barisPesanan as $baris) {
            $status = (string) $baris->status;
            $jumlahStatus[$status]++;
            if ($baris->selesai_dengan_catatan) {
                $selesaiDenganCatatan++;
            }
            if ($baris->id_pesanan_asal !== null) {
                $jumlahGaransi++;
            }
            if ($baris->bukan_garansi) {
                $jumlahBukanGaransi++;
            }
            $tanggal = $this->tanggalLokal($baris->waktu_pesan, $rentang['timezone']);

            if (isset($harian[$tanggal])) {
                $harian[$tanggal]['pesanan']++;
                $harian[$tanggal]['per_status'][$status]++;
            }
        }

        $totalPendapatan = 0.0;
        $barisBayar = DB::table('tb_pembayaran')
            ->where('status_bayar', Pembayaran::STATUS_LUNAS)
            ->whereNotNull('waktu_bayar')
            ->whereBetween('waktu_bayar', [$rentang['start_utc'], $rentang['end_utc']])
            ->get(['waktu_bayar', 'jumlah']);

        foreach ($barisBayar as $baris) {
            $totalPendapatan += (float) $baris->jumlah;
            $tanggal = $this->tanggalLokal($baris->waktu_bayar, $rentang['timezone']);

            if (isset($harian[$tanggal])) {
                $harian[$tanggal]['pendapatan'] += (float) $baris->jumlah;
            }
        }

        return [
            'periode' => $this->periode($rentang),
            'ringkasan' => [
                'total_pesanan' => array_sum($jumlahStatus),
                'total_pendapatan' => round($totalPendapatan, 2),
                'pesanan_per_status' => $jumlahStatus,
                'pesanan_selesai' => $jumlahStatus[Pesanan::STATUS_SELESAI],
                'pesanan_selesai_dengan_catatan' => $selesaiDenganCatatan,
                'jumlah_garansi' => $jumlahGaransi,
                'jumlah_bukan_garansi' => $jumlahBukanGaransi,
                'pesanan_batal' => $jumlahStatus[Pesanan::STATUS_DIBATALKAN] + $jumlahStatus[Pesanan::STATUS_DITOLAK],
            ],
            'harian' => $this->formatHarian($harian),
        ];
    }

    /**
     * Produktivitas: jumlah pesanan yang mulai dikerjakan menurut waktu mulai mekanik pertama;
     * satu mobil yang dikerjakan tim tetap dihitung satu.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, start_utc: CarbonImmutable, end_utc: CarbonImmutable, timezone: string}  $rentang
     * @return array<string, mixed>
     */
    public function produktivitas(array $rentang): array
    {
        $mulaiPerPesanan = DB::table('tb_pengerjaan')
            ->whereNotNull('waktu_mulai')
            ->select('id_pesanan')
            ->selectRaw('MIN(waktu_mulai) AS mulai')
            ->groupBy('id_pesanan');

        $barisKerja = DB::query()
            ->fromSub($mulaiPerPesanan, 'kerja')
            ->join('tb_pesanan', 'tb_pesanan.id_pesanan', '=', 'kerja.id_pesanan')
            ->whereBetween('kerja.mulai', [$rentang['start_utc'], $rentang['end_utc']])
            ->get(['kerja.mulai', 'tb_pesanan.status']);

        $jumlahStatus = array_fill_keys($this->statusPesanan(), 0);
        $harian = $this->kerangkaHarian($rentang['start'], $rentang['end'], fn (): array => [
            'pengerjaan' => 0,
            'per_status' => array_fill_keys($this->statusPesanan(), 0),
        ]);

        foreach ($barisKerja as $baris) {
            $status = (string) $baris->status;
            $jumlahStatus[$status]++;
            $tanggal = $this->tanggalLokal($baris->mulai, $rentang['timezone']);

            if (isset($harian[$tanggal])) {
                $harian[$tanggal]['pengerjaan']++;
                $harian[$tanggal]['per_status'][$status]++;
            }
        }

        return [
            'periode' => $this->periode($rentang),
            'ringkasan' => [
                'total_pengerjaan' => array_sum($jumlahStatus),
                'pengerjaan_selesai' => $jumlahStatus[Pesanan::STATUS_SELESAI],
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

        $jumlahJenis = ['tunai' => 0, 'transfer' => 0, 'garansi' => 0];
        $nominalJenis = ['tunai' => 0.0, 'transfer' => 0.0, 'garansi' => 0.0];

        foreach ($perJenis as $baris) {
            $jenis = (string) $baris->jenis_bayar;
            $jumlahJenis[$jenis] = (int) $baris->jumlah;
            $nominalJenis[$jenis] = (float) $baris->nominal;
        }

        $totalTransaksi = array_sum($jumlahJenis);
        $totalBerbayar = $jumlahJenis['tunai'] + $jumlahJenis['transfer'];
        $transaksiNonTunai = $jumlahJenis['transfer'];

        $harian = $this->kerangkaHarian($rentang['start'], $rentang['end'], fn (): array => [
            'transaksi' => 0,
            'nominal' => 0.0,
            'tunai' => 0,
            'non_tunai' => 0,
            'garansi' => 0,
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
            } elseif ((string) $baris->jenis_bayar === 'garansi') {
                $harian[$tanggal]['garansi']++;
            } else {
                $harian[$tanggal]['non_tunai']++;
            }
        }

        foreach ($harian as &$baris) {
            $berbayar = $baris['tunai'] + $baris['non_tunai'];
            $baris['rasio_non_tunai'] = $berbayar === 0
                ? 0.0
                : round(($baris['non_tunai'] / $berbayar) * 100, 2);
        }
        unset($baris);

        return [
            'periode' => $this->periode($rentang),
            'ringkasan' => [
                'total_transaksi' => $totalTransaksi,
                'total_nominal' => round(array_sum($nominalJenis), 2),
                'transaksi_tunai' => $jumlahJenis['tunai'],
                'transaksi_non_tunai' => $transaksiNonTunai,
                'transaksi_garansi' => $jumlahJenis['garansi'],
                'rasio_non_tunai' => $totalBerbayar === 0 ? 0.0 : round(($transaksiNonTunai / $totalBerbayar) * 100, 2),
                'nominal_per_jenis' => $nominalJenis,
            ],
            'harian' => $this->formatHarian($harian),
        ];
    }

    public function grafik(array $rentang, array $transaksi): array
    {
        $harian = [];
        foreach ($transaksi['harian'] as $hari) {
            $harian[$hari['tanggal']] = ['tanggal' => $hari['tanggal'], 'pesanan' => $hari['pesanan'], 'selesai' => 0, 'jasa' => 0.0, 'sparepart' => 0.0, 'lainnya' => 0.0];
        }

        $selesai = DB::table('tb_riwayat_status')
            ->select('id_pesanan')->selectRaw('MAX(waktu) as waktu')
            ->where('status', Pesanan::STATUS_SELESAI)
            ->whereIn('jenis_peristiwa', ['status_changed', 'berhenti'])
            ->groupBy('id_pesanan');
        $barisSelesai = DB::query()->fromSub($selesai, 'selesai')
            ->join('tb_pesanan', 'tb_pesanan.id_pesanan', '=', 'selesai.id_pesanan')
            ->where('tb_pesanan.status', Pesanan::STATUS_SELESAI)
            ->whereBetween('selesai.waktu', [$rentang['start_utc'], $rentang['end_utc']])
            ->get(['selesai.waktu']);
        foreach ($barisSelesai as $baris) {
            $harian[$this->tanggalLokal($baris->waktu, $rentang['timezone'])]['selesai']++;
        }

        $jasa = DB::table('tb_detail_layanan')->where('status_persetujuan', 'disetujui')
            ->select('id_pesanan')->selectRaw('SUM(subtotal) as jumlah')->groupBy('id_pesanan');
        $sparepart = DB::table('tb_detail_sparepart')->where('status_persetujuan', 'disetujui')
            ->select('id_pesanan')->selectRaw('SUM(subtotal) as jumlah')->groupBy('id_pesanan');
        $pembayaran = DB::table('tb_pembayaran')
            ->leftJoinSub($jasa, 'jasa', 'jasa.id_pesanan', '=', 'tb_pembayaran.id_pesanan')
            ->leftJoinSub($sparepart, 'sparepart', 'sparepart.id_pesanan', '=', 'tb_pembayaran.id_pesanan')
            ->where('status_bayar', Pembayaran::STATUS_LUNAS)
            ->whereBetween('waktu_bayar', [$rentang['start_utc'], $rentang['end_utc']])
            ->get(['waktu_bayar', 'tb_pembayaran.jumlah', 'jasa.jumlah as jasa', 'sparepart.jumlah as sparepart']);
        foreach ($pembayaran as $bayar) {
            $tanggal = $this->tanggalLokal($bayar->waktu_bayar, $rentang['timezone']);
            $harian[$tanggal]['jasa'] += (float) $bayar->jasa;
            $harian[$tanggal]['sparepart'] += (float) $bayar->sparepart;
            $harian[$tanggal]['lainnya'] += (float) $bayar->jumlah - (float) $bayar->jasa - (float) $bayar->sparepart;
        }

        $terpakai = DB::table('tb_detail_sparepart')
            ->join('tb_sparepart', 'tb_sparepart.id_sparepart', '=', 'tb_detail_sparepart.id_sparepart')
            ->where('tb_detail_sparepart.status_persetujuan', 'disetujui')
            ->whereBetween('tb_detail_sparepart.created_at', [$rentang['start_utc'], $rentang['end_utc']])
            ->select('tb_sparepart.id_sparepart', 'tb_sparepart.nama')
            ->selectRaw('SUM(tb_detail_sparepart.jumlah) as jumlah')
            ->groupBy('tb_sparepart.id_sparepart', 'tb_sparepart.nama')
            ->orderByDesc('jumlah')->orderBy('tb_sparepart.nama')->limit(5)->get()
            ->map(fn ($item) => ['nama' => $item->nama, 'jumlah' => (int) $item->jumlah])->all();

        return ['harian' => array_values($harian), 'sparepart' => $terpakai];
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
            Pesanan::STATUS_SIAP_DICEK,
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
