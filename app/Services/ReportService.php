<?php

namespace App\Services;

use App\Models\DetailSparepart;
use App\Models\Pembayaran;
use App\Models\Pembelian;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use App\Models\Sparepart;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Perhitungan laporan owner: rekap transaksi, produktivitas, dan rasio non-tunai;
 * dipakai bersama oleh API mobile dan halaman web.
 */
class ReportService
{
    public const RENTANG_MAKS_HARI = 366;

    /** PDF dibatasi 5 bulan kalender; rincian harian setahun terlalu tebal. */
    public const RENTANG_PDF_MAKS_BULAN = 5;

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
     * Batas khusus PDF: bulan tanggal mulai dan bulan tanggal akhir tidak boleh
     * berselisih 5 atau lebih, jadi paling banyak 5 bulan kalender.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, timezone: string}  $rentang
     */
    public function melebihiBatasPdf(array $rentang): bool
    {
        $bulan = (int) round($rentang['start']->startOfMonth()->diffInMonths($rentang['end']->startOfMonth()));

        return $bulan >= self::RENTANG_PDF_MAKS_BULAN;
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
     * Stok saat ini dan pemakaian sparepart periode ini. Pemakaian hanya dari detail
     * disetujui, karena stok baru berkurang saat pelanggan menyetujui.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, start_utc: CarbonImmutable, end_utc: CarbonImmutable, timezone: string}  $rentang
     * @return array<string, mixed>
     */
    public function stokSparepart(array $rentang): array
    {
        $total = DetailSparepart::query()
            ->disetujui()
            ->whereBetween('created_at', [$rentang['start_utc'], $rentang['end_utc']])
            ->selectRaw('COALESCE(SUM(jumlah), 0) AS unit_terpakai')
            ->selectRaw('COALESCE(SUM(subtotal), 0) AS nilai_pemakaian')
            ->first();

        $ringkasanStok = Sparepart::query()
            ->selectRaw('COUNT(*) AS total_item')
            ->selectRaw('COALESCE(SUM(CASE WHEN stok = 0 THEN 1 ELSE 0 END), 0) AS stok_habis')
            ->selectRaw('COALESCE(SUM(CASE WHEN stok > 0 AND stok <= stok_minimal THEN 1 ELSE 0 END), 0) AS stok_menipis')
            ->first();

        $pemakaian = DetailSparepart::query()
            ->disetujui()
            ->join('tb_sparepart', 'tb_sparepart.id_sparepart', '=', 'tb_detail_sparepart.id_sparepart')
            ->whereBetween('tb_detail_sparepart.created_at', [$rentang['start_utc'], $rentang['end_utc']])
            ->groupBy('tb_sparepart.id_sparepart', 'tb_sparepart.nama', 'tb_sparepart.satuan', 'tb_sparepart.stok', 'tb_sparepart.stok_minimal')
            ->select(['tb_sparepart.nama', 'tb_sparepart.satuan', 'tb_sparepart.stok', 'tb_sparepart.stok_minimal'])
            ->selectRaw('SUM(tb_detail_sparepart.jumlah) AS jumlah_terpakai')
            ->selectRaw('SUM(tb_detail_sparepart.subtotal) AS nilai_terpakai')
            ->orderByDesc('jumlah_terpakai')
            ->orderBy('tb_sparepart.nama')
            ->limit(10)
            ->get()
            ->map(fn ($baris): array => [
                'nama' => (string) $baris->nama,
                'satuan' => (string) $baris->satuan,
                'jumlah_terpakai' => (int) $baris->jumlah_terpakai,
                'nilai_terpakai' => round((float) $baris->nilai_terpakai, 2),
                'stok' => (int) $baris->stok,
                'stok_minimal' => (int) $baris->stok_minimal,
            ])
            ->all();

        $stokKritis = Sparepart::query()
            ->whereColumn('stok', '<=', 'stok_minimal')
            ->orderBy('stok')
            ->orderBy('nama')
            ->limit(20)
            ->get(['nama', 'satuan', 'stok', 'stok_minimal'])
            ->map(fn (Sparepart $item): array => [
                'nama' => $item->nama,
                'satuan' => $item->satuan,
                'stok' => (int) $item->stok,
                'stok_minimal' => (int) $item->stok_minimal,
                'status' => $this->statusStok((int) $item->stok, (int) $item->stok_minimal),
            ])
            ->all();

        // Nilai persediaan dipisah: modal (harga beli rata-rata) dan potensi jual.
        $nilai = Sparepart::query()
            ->selectRaw('COALESCE(SUM(harga_beli * stok), 0) AS modal')
            ->selectRaw('COALESCE(SUM(harga * stok), 0) AS jual')
            ->first();

        return [
            'periode' => $this->periode($rentang),
            'ringkasan' => [
                'total_item' => (int) ($ringkasanStok->total_item ?? 0),
                'stok_habis' => (int) ($ringkasanStok->stok_habis ?? 0),
                'stok_menipis' => (int) ($ringkasanStok->stok_menipis ?? 0),
                'unit_terpakai' => (int) ($total->unit_terpakai ?? 0),
                'nilai_pemakaian' => round((float) ($total->nilai_pemakaian ?? 0), 2),
                'nilai_modal' => round((float) ($nilai->modal ?? 0), 2),
                'nilai_jual' => round((float) ($nilai->jual ?? 0), 2),
            ],
            'pemakaian' => $pemakaian,
            'stok_kritis' => $stokKritis,
        ];
    }

    /**
     * Rekap pembelian sparepart periode ini: tunai, utang, dan per pemasok.
     * Nota yang dibatalkan tidak dihitung.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, timezone: string}  $rentang
     * @return array<string, mixed>
     */
    public function pembelian(array $rentang): array
    {
        $dasar = Pembelian::query()
            ->whereNull('dibatalkan_at')
            ->whereBetween('tanggal', [$rentang['start']->toDateString(), $rentang['end']->toDateString()]);

        $ringkasan = (clone $dasar)
            ->selectRaw('COUNT(*) AS jumlah_nota')
            ->selectRaw('COALESCE(SUM(total), 0) AS total')
            ->selectRaw("COALESCE(SUM(CASE WHEN status_bayar = 'tunai' THEN total ELSE 0 END), 0) AS tunai")
            ->selectRaw("COALESCE(SUM(CASE WHEN status_bayar = 'utang' THEN total ELSE 0 END), 0) AS utang")
            ->first();

        $utangBelumLunas = (clone $dasar)
            ->where('status_bayar', Pembelian::STATUS_UTANG)
            ->whereNull('dibayar_at')
            ->sum('total');

        $perPemasok = (clone $dasar)
            ->join('tb_pemasok', 'tb_pemasok.id_pemasok', '=', 'tb_pembelian.id_pemasok')
            ->select('tb_pemasok.nama')
            ->selectRaw('COUNT(*) AS jumlah_nota')
            ->selectRaw('COALESCE(SUM(tb_pembelian.total), 0) AS total')
            ->groupBy('tb_pemasok.id_pemasok', 'tb_pemasok.nama')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($baris): array => [
                'nama' => (string) $baris->nama,
                'jumlah_nota' => (int) $baris->jumlah_nota,
                'total' => round((float) $baris->total, 2),
            ])
            ->all();

        return [
            'periode' => $this->periode($rentang),
            'ringkasan' => [
                'jumlah_nota' => (int) ($ringkasan->jumlah_nota ?? 0),
                'total' => round((float) ($ringkasan->total ?? 0), 2),
                'tunai' => round((float) ($ringkasan->tunai ?? 0), 2),
                'utang' => round((float) ($ringkasan->utang ?? 0), 2),
                'utang_belum_lunas' => round((float) $utangBelumLunas, 2),
            ],
            'per_pemasok' => $perPemasok,
        ];
    }

    /**
     * Kinerja per mekanik. Satu pesanan yang dikerjakan tim dihitung satu untuk setiap
     * mekanik, jadi jumlah per mekanik bisa melebihi total pesanan unik.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, start_utc: CarbonImmutable, end_utc: CarbonImmutable, timezone: string}  $rentang
     * @return array<string, mixed>
     */
    public function kinerjaMekanik(array $rentang): array
    {
        $baris = DB::table('tb_pengerjaan')
            ->join('tb_mekanik', 'tb_mekanik.id_mekanik', '=', 'tb_pengerjaan.id_mekanik')
            ->join('tb_pesanan', 'tb_pesanan.id_pesanan', '=', 'tb_pengerjaan.id_pesanan')
            ->whereNotNull('tb_pengerjaan.waktu_mulai')
            ->whereBetween('tb_pengerjaan.waktu_mulai', [$rentang['start_utc'], $rentang['end_utc']])
            ->get([
                'tb_mekanik.id_mekanik',
                'tb_mekanik.nama',
                'tb_mekanik.aktif',
                'tb_mekanik.deleted_at',
                'tb_pengerjaan.id_pesanan',
                'tb_pengerjaan.peran',
                'tb_pengerjaan.waktu_mulai',
                'tb_pengerjaan.waktu_selesai',
                'tb_pengerjaan.dilepas_at',
                'tb_pesanan.status',
            ]);

        $perMekanik = [];
        $statusPesanan = [];

        foreach ($baris as $item) {
            $idMekanik = (int) $item->id_mekanik;
            $idPesanan = (int) $item->id_pesanan;

            $perMekanik[$idMekanik] ??= [
                'id_mekanik' => $idMekanik,
                'nama' => (string) $item->nama,
                'aktif' => (bool) $item->aktif,
                'dihapus' => $item->deleted_at !== null,
                'pesanan' => [],
                'sebagai_penanggung_jawab' => 0,
                'jumlah_penugasan' => 0,
                'total_menit' => 0,
                'penugasan_terhitung' => 0,
                'sedang_berjalan' => 0,
                'terakhir_mulai' => null,
            ];

            $perMekanik[$idMekanik]['jumlah_penugasan']++;
            $perMekanik[$idMekanik]['pesanan'][$idPesanan] = (string) $item->status;
            $statusPesanan[$idPesanan] = (string) $item->status;

            if ((string) $item->peran === Pengerjaan::PERAN_PENANGGUNG_JAWAB) {
                $perMekanik[$idMekanik]['sebagai_penanggung_jawab']++;
            }

            $mulai = CarbonImmutable::parse((string) $item->waktu_mulai, 'UTC');
            $menit = $this->menitKerja($item->waktu_mulai, $item->waktu_selesai, $item->dilepas_at);

            if ($menit === null) {
                $perMekanik[$idMekanik]['sedang_berjalan']++;
            } elseif ($menit > 0) {
                $perMekanik[$idMekanik]['total_menit'] += $menit;
                $perMekanik[$idMekanik]['penugasan_terhitung']++;
            }

            $terakhir = $perMekanik[$idMekanik]['terakhir_mulai'];
            if ($terakhir === null || $mulai->greaterThan($terakhir)) {
                $perMekanik[$idMekanik]['terakhir_mulai'] = $mulai;
            }
        }

        $daftar = [];

        foreach ($perMekanik as $data) {
            $jumlahPesanan = count($data['pesanan']);
            $selesai = count(array_filter(
                $data['pesanan'],
                fn (string $status): bool => $status === Pesanan::STATUS_SELESAI,
            ));

            $daftar[] = [
                'id_mekanik' => $data['id_mekanik'],
                'nama' => $data['nama'],
                'aktif' => $data['aktif'],
                'dihapus' => $data['dihapus'],
                'jumlah_pesanan' => $jumlahPesanan,
                'pesanan_selesai' => $selesai,
                'sebagai_penanggung_jawab' => $data['sebagai_penanggung_jawab'],
                'jumlah_penugasan' => $data['jumlah_penugasan'],
                'total_menit' => $data['total_menit'],
                'rata_rata_menit' => $data['penugasan_terhitung'] === 0
                    ? 0
                    : (int) round($data['total_menit'] / $data['penugasan_terhitung']),
                'sedang_berjalan' => $data['sedang_berjalan'],
                'persen_selesai' => $jumlahPesanan === 0 ? 0.0 : round(($selesai / $jumlahPesanan) * 100, 2),
                'terakhir_mulai' => $data['terakhir_mulai']?->setTimezone($rentang['timezone'])->format('Y-m-d H:i'),
            ];
        }

        usort($daftar, fn (array $a, array $b): int => [$b['jumlah_pesanan'], $b['total_menit'], $a['nama']]
            <=> [$a['jumlah_pesanan'], $a['total_menit'], $b['nama']]);

        return [
            'periode' => $this->periode($rentang),
            'ringkasan' => [
                'total_mekanik' => count($daftar),
                'total_penugasan' => count($baris),
                'total_pesanan_unik' => count($statusPesanan),
                'total_pesanan_selesai_unik' => count(array_filter(
                    $statusPesanan,
                    fn (string $status): bool => $status === Pesanan::STATUS_SELESAI,
                )),
                'total_menit_kerja' => array_sum(array_column($daftar, 'total_menit')),
            ],
            'daftar' => $daftar,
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
            Pesanan::STATUS_SIAP_DICEK,
            Pesanan::STATUS_SELESAI,
            Pesanan::STATUS_DIBATALKAN,
        ];
    }

    /**
     * Durasi satu penugasan dalam menit. `null` berarti masih berjalan, bukan nol.
     */
    private function menitKerja(mixed $mulai, mixed $selesai, mixed $dilepas): ?int
    {
        $akhir = $selesai ?? $dilepas;

        if ($akhir === null) {
            return null;
        }

        $detik = CarbonImmutable::parse((string) $akhir, 'UTC')->getTimestamp()
            - CarbonImmutable::parse((string) $mulai, 'UTC')->getTimestamp();

        return (int) round($detik / 60);
    }

    private function statusStok(int $stok, int $stokMinimal): string
    {
        if ($stok === 0) {
            return 'habis';
        }

        return $stok <= $stokMinimal ? 'menipis' : 'aman';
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
