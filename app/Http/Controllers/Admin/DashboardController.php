<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DetailLayanan;
use App\Models\DetailSparepart;
use App\Models\Mekanik;
use App\Models\Pembayaran;
use App\Models\Pembelian;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\Sparepart;
use App\Support\WaktuBisnis;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Dashboard admin: ringkasan aktivitas bengkel hari ini, dihitung dari server. */
class DashboardController extends Controller
{
    /** Jumlah antrean per halaman pada panel "Pesanan Masuk". */
    private const int ANTREAN_PER_HALAMAN = 5;

    /** Rentang deret harian yang dipakai kartu mini dan panel grafik. */
    private const int RENTANG_BAKU = 14;

    /** Pilihan rentang yang boleh datang dari query `rentang`. */
    private const array RENTANG_TERSEDIA = [14, 30, 90];

    public function index(Request $request): View
    {
        $rentang = $this->rentangTren($request);
        $lewatDeadline = $this->lewatDeadline();

        return view('index', [
            'ringkasan' => $this->ringkasanHariIni($lewatDeadline),
            'slotHariIni' => $this->slotHariIni(),
            'pesananMasuk' => $this->pesananMasuk($request),
            'menungguKedatangan' => Pesanan::with('pelanggan')
                ->where('status', Pesanan::STATUS_DITERIMA)
                ->whereNull('datang_at')
                ->orderBy('waktu_pesan')
                ->limit(5)
                ->get(),
            'daftarMekanik' => $this->daftarMekanik(),
            'perluTindakan' => $this->perluTindakan($lewatDeadline),
            'marginSparepart' => $this->marginSparepart(),
            'tren' => $this->trenHarian($rentang),
            'rentangTren' => $rentang,
            'rentangTersedia' => self::RENTANG_TERSEDIA,
        ]);
    }

    /**
     * Empat angka kartu statistik.
     *
     * @return array<string, int>
     */
    private function ringkasanHariIni(int $lewatDeadline): array
    {
        // "Hari ini" mengikuti kalender bisnis (WIB). `whereDate(..., today())`
        // akan salah antara 00:00–07:00 WIB karena UTC masih hari kemarin.
        $hariIni = WaktuBisnis::tanggalHariIni();
        [$mulaiUtc, $berikutnyaUtc] = WaktuBisnis::utcBounds($hariIni);

        return [
            'total_booking_hari_ini' => Pesanan::where('waktu_pesan', '>=', $mulaiUtc)
                ->where('waktu_pesan', '<', $berikutnyaUtc)
                ->count(),
            'menunggu_antrean' => Pesanan::where('status', Pesanan::STATUS_MENUNGGU)->count(),
            'sedang_dikerjakan' => Pesanan::where('status', Pesanan::STATUS_DIKERJAKAN)->count(),
            'menunggu_persetujuan' => $this->estimasiMenunggu(),
            'perlu_penugasan' => $this->perluPenugasan(),
            'belum_datang' => $this->belumDatang(),
            // Diambil dari waktu pesanan ditandai selesai di riwayat, bukan
            // updated_at yang ikut berubah setiap pesanan disentuh.
            'selesai_hari_ini' => Pesanan::where('status', Pesanan::STATUS_SELESAI)
                ->whereHas('riwayatStatus', fn ($q) => $q
                    ->where('status', Pesanan::STATUS_SELESAI)
                    ->where('waktu', '>=', $mulaiUtc)
                    ->where('waktu', '<', $berikutnyaUtc))
                ->count(),
            'lewat_deadline' => $lewatDeadline,
        ];
    }

    /**
     * Baris panel "Perlu Tindakan Hari Ini", satu baris per alasan. Baris
     * bernilai nol dibuang supaya panel hanya berisi pekerjaan nyata.
     *
     * Mobil siap dicek yang lewat batas ambil ikut dihitung; blokir pelanggan
     * dikelola di menu Pelanggan, jadi tidak masuk panel ini.
     *
     * @return list<array{kunci: string, label: string, jumlah: int, batas: string, bawaan: string, url: string}>
     */
    private function perluTindakan(int $lewatDeadline): array
    {
        $baris = [
            [
                'kunci' => 'estimasi',
                'label' => 'Estimasi belum dijawab pelanggan',
                'jumlah' => $this->estimasiMenunggu(),
                'batas' => 'Batas jawab 24 jam sejak item dicatat',
                'bawaan' => 'Pesanan dibatalkan sistem, tanpa biaya pemeriksaan',
                'url' => route('admin.pesanan.index', ['status' => Pesanan::STATUS_DITERIMA]),
            ],
            [
                'kunci' => 'belum-diperiksa',
                'label' => 'Mobil sudah datang, estimasi belum dicatat',
                'jumlah' => $this->belumDiperiksa(),
                'batas' => 'Muncul 1 jam setelah Mobil Datang',
                'bawaan' => 'Tanpa batas otomatis; catat estimasi jasa dan sparepart',
                'url' => route('admin.pesanan.index', ['status' => Pesanan::STATUS_DITERIMA]),
            ],
            [
                'kunci' => 'tambahan',
                'label' => 'Tambahan belum dijawab pelanggan',
                'jumlah' => $this->tambahanMenunggu(),
                'batas' => 'Muncul 1 jam setelah dikirim, bersamaan dengan pengingat ke pelanggan',
                'bawaan' => 'Tanpa batas otomatis; telepon pelanggan lalu catat jawabannya',
                'url' => route('admin.pesanan.index', ['status' => Pesanan::STATUS_DIKERJAKAN]),
            ],
            [
                'kunci' => 'belum-datang',
                'label' => 'Mobil belum ditandai datang padahal slotnya lewat',
                'jumlah' => $this->belumDatang(),
                'batas' => 'Toleransi keterlambatan '.(int) config('app.toleransi_telat_menit').' menit setelah jam slot',
                'bawaan' => 'Otomatis hangus saat bengkel tutup tanpa Mobil Datang; sebelum itu bisa Walk-in',
                'url' => route('admin.pesanan.index', ['status' => Pesanan::STATUS_DITERIMA]),
            ],
            [
                'kunci' => 'penugasan',
                'label' => 'Dikerjakan tanpa mekanik yang ditugaskan',
                'jumlah' => $this->perluPenugasan(),
                'batas' => 'Tanpa batas: deadline tetap berjalan',
                'bawaan' => 'Admin menugaskan mekanik di detail pesanan',
                'url' => route('admin.pesanan.index', ['status' => Pesanan::STATUS_DIKERJAKAN]),
            ],
            [
                'kunci' => 'belum-diambil',
                'label' => 'Mobil siap dicek belum diambil lewat 3 hari',
                'jumlah' => Pesanan::where('status', Pesanan::STATUS_SIAP_DICEK)->where('hari_inap', '>', 0)->count(),
                'batas' => 'Batas ambil '.(int) config('app.batas_ambil_hari', 3).' hari sejak Siap Dicek',
                'bawaan' => 'Biaya penitipan per hari masuk tagihan',
                'url' => route('admin.pesanan.index', ['status' => Pesanan::STATUS_SIAP_DICEK]),
            ],
            [
                'kunci' => 'servis-ulang',
                'label' => 'Servis ulang 2 kali atau lebih',
                'jumlah' => Pesanan::where('servis_ulang', '>=', 2)
                    ->whereIn('status', [Pesanan::STATUS_DIKERJAKAN, Pesanan::STATUS_SIAP_DICEK])
                    ->count(),
                'batas' => 'Tanpa batas otomatis; tawarkan pelanggan berhenti',
                'bawaan' => 'Pelanggan tetap boleh minta perbaikan lagi',
                'url' => route('admin.pesanan.index', ['servis_ulang' => 2]),
            ],
            [
                'kunci' => 'lewat-deadline',
                'label' => 'Lewat target selesai',
                'jumlah' => $lewatDeadline,
                'batas' => 'Target per pesanan di kolom target_selesai_at',
                'bawaan' => 'Jadwalkan ulang deadline dari detail pesanan',
                'url' => route('admin.pesanan.index', ['overdue' => 1]),
            ],
            [
                'kunci' => 'belum-dibayar',
                'label' => 'Selesai belum dibayar',
                'jumlah' => $this->belumDibayar(),
                'batas' => 'Garansi 14 hari baru mulai setelah lunas',
                'bawaan' => 'Tanpa batas otomatis; catat pembayaran saat pelanggan membayar',
                'url' => route('admin.pesanan.index', ['status' => Pesanan::STATUS_SELESAI]),
            ],
            [
                'kunci' => 'stok-kritis',
                'label' => 'Sparepart menipis atau habis',
                'jumlah' => $this->stokKritis(),
                'batas' => 'Stok menyentuh batas minimal',
                'bawaan' => 'Catat pembelian agar stok bertambah',
                'url' => route('admin.sparepart.index'),
            ],
            [
                'kunci' => 'utang-pembelian',
                'label' => 'Utang pembelian jatuh tempo',
                'jumlah' => $this->utangJatuhTempo(),
                'batas' => 'Jatuh tempo hari ini atau sudah lewat',
                'bawaan' => 'Tanpa blokir; tandai lunas setelah dibayar ke pemasok',
                'url' => route('admin.pembelian.index', ['status_bayar' => Pembelian::STATUS_UTANG]),
            ],
        ];

        return array_values(array_filter(
            $baris,
            fn (array $baris): bool => $baris['jumlah'] > 0
        ));
    }

    /**
     * Deret harian untuk kartu mini dan panel grafik, dibungkus menurut tanggal
     * bisnis (WIB) supaya pesanan pukul 06.00 WIB tidak dihitung hari kemarin.
     *
     * @return array{hari: list<array{tanggal: string, label: string, masuk: int, selesai: int, jasa: float, sparepart: float}>, masuk: list<int>, selesai: list<int>, jasa: list<float>, sparepart: list<float>}
     */
    private function trenHarian(int $jumlahHari): array
    {
        $zona = (string) config('app.business_timezone', 'Asia/Jakarta');
        $akhir = CarbonImmutable::now($zona)->endOfDay();
        $awal = $akhir->subDays($jumlahHari - 1)->startOfDay();
        [$mulaiUtc, $sampaiUtc] = [$awal->setTimezone('UTC'), $akhir->setTimezone('UTC')];

        $hari = [];

        for ($penunjuk = 0; $penunjuk < $jumlahHari; $penunjuk++) {
            $tanggal = $awal->addDays($penunjuk);
            $hari[$tanggal->toDateString()] = [
                'tanggal' => $tanggal->toDateString(),
                'label' => $tanggal->translatedFormat('d M'),
                'masuk' => 0,
                'selesai' => 0,
                'jasa' => 0.0,
                'sparepart' => 0.0,
            ];
        }

        foreach (Pesanan::whereBetween('waktu_pesan', [$mulaiUtc, $sampaiUtc])->get(['waktu_pesan']) as $baris) {
            $kunci = $this->tanggalLokal($baris->waktu_pesan, $zona);

            if (isset($hari[$kunci])) {
                $hari[$kunci]['masuk']++;
            }
        }

        $selesai = DB::table('tb_riwayat_status')
            ->where('status', Pesanan::STATUS_SELESAI)
            ->whereBetween('waktu', [$mulaiUtc, $sampaiUtc])
            ->get(['waktu']);

        foreach ($selesai as $baris) {
            $kunci = $this->tanggalLokal($baris->waktu, $zona);

            if (isset($hari[$kunci])) {
                $hari[$kunci]['selesai']++;
            }
        }

        foreach ($this->rincianPesananLunas($mulaiUtc, $sampaiUtc, $zona) as $kunci => $nilai) {
            if (isset($hari[$kunci])) {
                $hari[$kunci]['jasa'] += $nilai['jasa'];
                $hari[$kunci]['sparepart'] += $nilai['sparepart'];
            }
        }

        $deret = array_values($hari);

        return [
            'hari' => $deret,
            'masuk' => array_column($deret, 'masuk'),
            'selesai' => array_column($deret, 'selesai'),
            'jasa' => array_column($deret, 'jasa'),
            'sparepart' => array_column($deret, 'sparepart'),
        ];
    }

    /**
     * Biaya jasa dan sparepart per tanggal bayar. `tb_pembayaran.id_pesanan` unik,
     * jadi satu pesanan lunas hanya menyumbang satu tanggal; rincian yang belum
     * disetujui pelanggan tidak dihitung karena belum masuk tagihan.
     *
     * @return array<string, array{jasa: float, sparepart: float}>
     */
    private function rincianPesananLunas(CarbonImmutable $mulaiUtc, CarbonImmutable $sampaiUtc, string $zona): array
    {
        $pembayaranLunas = DB::table('tb_pembayaran')
            ->where('status_bayar', Pembayaran::STATUS_LUNAS)
            ->whereNotNull('waktu_bayar')
            ->whereBetween('waktu_bayar', [$mulaiUtc, $sampaiUtc])
            ->orderBy('waktu_bayar')
            ->get(['id_pesanan', 'waktu_bayar']);

        if ($pembayaranLunas->isEmpty()) {
            return [];
        }

        $idPesanan = $pembayaranLunas->pluck('id_pesanan')->all();

        $jasa = DB::table('tb_detail_layanan')
            ->whereIn('id_pesanan', $idPesanan)
            ->where('status_persetujuan', DetailLayanan::PERSETUJUAN_DISETUJUI)
            ->selectRaw('id_pesanan, SUM(subtotal) as total')
            ->groupBy('id_pesanan')
            ->get()
            ->keyBy('id_pesanan');

        $sparepart = DB::table('tb_detail_sparepart')
            ->whereIn('id_pesanan', $idPesanan)
            ->where('status_persetujuan', DetailSparepart::PERSETUJUAN_DISETUJUI)
            ->selectRaw('id_pesanan, SUM(subtotal) as total')
            ->groupBy('id_pesanan')
            ->get()
            ->keyBy('id_pesanan');

        $hasil = [];

        foreach ($pembayaranLunas as $bayar) {
            $kunci = $this->tanggalLokal($bayar->waktu_bayar, $zona);
            $hasil[$kunci]['jasa'] ??= 0.0;
            $hasil[$kunci]['sparepart'] ??= 0.0;
            $hasil[$kunci]['jasa'] += (float) ($jasa[$bayar->id_pesanan]->total ?? 0);
            $hasil[$kunci]['sparepart'] += (float) ($sparepart[$bayar->id_pesanan]->total ?? 0);
        }

        return $hasil;
    }

    /** Pesanan diterima yang slotnya sudah lewat toleransi dan belum ditandai datang. */
    private function belumDatang(): int
    {
        return Pesanan::query()
            ->where('status', Pesanan::STATUS_DITERIMA)
            ->whereNotNull('id_slot')
            ->whereHas('slot', fn ($q) => $q->whereDate('tanggal', '<=', WaktuBisnis::tanggalHariIni()))
            ->with('slot')
            ->get()
            ->filter(fn (Pesanan $pesanan): bool => $pesanan->bolehTandaiKedatangan())
            ->count();
    }

    /** Pesanan diterima yang masih punya item estimasi menunggu jawaban. */
    private function estimasiMenunggu(): int
    {
        return Pesanan::query()
            ->where('status', Pesanan::STATUS_DITERIMA)
            ->where(fn ($q) => $q
                ->whereHas('detailLayanan', fn ($d) => $d->estimasi()->menunggu())
                ->orWhereHas('detailSparepart', fn ($d) => $d->estimasi()->menunggu()))
            ->count();
    }

    /** Mobil sudah datang lebih dari 1 jam tetapi belum punya satu pun jasa atau sparepart. */
    private function belumDiperiksa(): int
    {
        return Pesanan::query()
            ->where('status', Pesanan::STATUS_DITERIMA)
            ->where('datang_at', '<=', now()->subHour())
            ->whereDoesntHave('detailLayanan')
            ->whereDoesntHave('detailSparepart')
            ->count();
    }

    /** Pesanan dikerjakan dengan tambahan yang belum dijawab lebih dari 1 jam. */
    private function tambahanMenunggu(): int
    {
        $lama = fn ($d) => $d->menunggu()->where('created_at', '<=', now()->subMinutes((int) config('app.persetujuan_pengingat_menit')));

        return Pesanan::query()
            ->where('status', Pesanan::STATUS_DIKERJAKAN)
            ->where(fn ($q) => $q->whereHas('detailLayanan', $lama)->orWhereHas('detailSparepart', $lama))
            ->count();
    }

    /** Pesanan selesai yang belum dicatat lunas. */
    private function belumDibayar(): int
    {
        return Pesanan::query()
            ->where('status', Pesanan::STATUS_SELESAI)
            ->whereDoesntHave('pembayaran', fn ($p) => $p->where('status_bayar', Pembayaran::STATUS_LUNAS))
            ->count();
    }

    /** Sparepart yang stoknya sudah menyentuh batas minimal. */
    private function stokKritis(): int
    {
        return Sparepart::whereColumn('stok', '<=', 'stok_minimal')->count();
    }

    /** Utang pembelian yang jatuh tempo hari ini atau sudah lewat. */
    private function utangJatuhTempo(): int
    {
        return Pembelian::query()->belumLunas()
            ->whereDate('jatuh_tempo', '<=', WaktuBisnis::tanggalHariIni())
            ->count();
    }

    /**
     * Margin (laba kotor) sparepart bulan berjalan dihitung sistem: (harga jual
     * saat dipakai − harga beli rata-rata) × unit yang disetujui pelanggan.
     *
     * @return array{label: string, total: float, unit: int, per_item: list<array{nama: string, satuan: string, unit: int, penjualan: float, margin: float}>}
     */
    private function marginSparepart(): array
    {
        $sekarang = WaktuBisnis::sekarang();

        $dasar = DB::table('tb_detail_sparepart')
            ->join('tb_sparepart', 'tb_sparepart.id_sparepart', '=', 'tb_detail_sparepart.id_sparepart')
            ->join('tb_pesanan', 'tb_pesanan.id_pesanan', '=', 'tb_detail_sparepart.id_pesanan')
            ->where('tb_detail_sparepart.status_persetujuan', 'disetujui')
            ->whereNotIn('tb_pesanan.status', [Pesanan::STATUS_DITOLAK, Pesanan::STATUS_DIBATALKAN])
            ->whereBetween('tb_detail_sparepart.created_at', [
                $sekarang->copy()->startOfMonth()->utc(),
                $sekarang->copy()->utc(),
            ]);

        $ringkasan = (clone $dasar)
            ->selectRaw('COALESCE(SUM(tb_detail_sparepart.jumlah), 0) AS unit')
            ->selectRaw('COALESCE(SUM((tb_detail_sparepart.harga - tb_sparepart.harga_beli) * tb_detail_sparepart.jumlah), 0) AS margin')
            ->first();

        $perItem = (clone $dasar)
            ->groupBy('tb_sparepart.id_sparepart', 'tb_sparepart.nama', 'tb_sparepart.satuan', 'tb_sparepart.harga_beli')
            ->select('tb_sparepart.nama', 'tb_sparepart.satuan', 'tb_sparepart.harga_beli')
            ->selectRaw('SUM(tb_detail_sparepart.jumlah) AS unit')
            ->selectRaw('COALESCE(SUM(tb_detail_sparepart.subtotal), 0) AS penjualan')
            ->selectRaw('SUM((tb_detail_sparepart.harga - tb_sparepart.harga_beli) * tb_detail_sparepart.jumlah) AS margin')
            ->orderByDesc('margin')
            ->limit(5)
            ->get()
            ->map(fn ($item): array => [
                'nama' => (string) $item->nama,
                'satuan' => (string) $item->satuan,
                'unit' => (int) $item->unit,
                'penjualan' => round((float) $item->penjualan, 2),
                'margin' => round((float) $item->margin, 2),
            ])
            ->all();

        return [
            'label' => $sekarang->copy()->startOfMonth()->translatedFormat('F Y'),
            'total' => round((float) ($ringkasan->margin ?? 0), 2),
            'unit' => (int) ($ringkasan->unit ?? 0),
            'per_item' => $perItem,
        ];
    }

    /** Pesanan dikerjakan yang tidak punya penugasan mekanik aktif. */
    private function perluPenugasan(): int
    {
        return Pesanan::where('status', Pesanan::STATUS_DIKERJAKAN)
            ->whereDoesntHave('pengerjaan', fn ($q) => $q->aktif())
            ->count();
    }

    /** Jumlah pesanan aktif yang target selesainya sudah lewat. */
    private function lewatDeadline(): int
    {
        return Pesanan::whereNotNull('target_selesai_at')
            ->whereNotIn('status', [
                Pesanan::STATUS_SELESAI,
                Pesanan::STATUS_DITOLAK,
                Pesanan::STATUS_DIBATALKAN,
            ])
            ->where('target_selesai_at', '<', now())
            ->count();
    }

    /** Rentang deret dari query, dengan fallback ke bawaan bila nilainya asing. */
    private function rentangTren(Request $request): int
    {
        $diminta = (int) $request->query('rentang');

        return in_array($diminta, self::RENTANG_TERSEDIA, true) ? $diminta : self::RENTANG_BAKU;
    }

    private function tanggalLokal(mixed $waktu, string $zona): string
    {
        return CarbonImmutable::parse((string) $waktu, 'UTC')->setTimezone($zona)->toDateString();
    }

    /**
     * Slot jadwal hari ini beserta sisa kuotanya.
     *
     * @return Collection<int, SlotJadwal>
     */
    private function slotHariIni(): Collection
    {
        return SlotJadwal::whereDate('tanggal', WaktuBisnis::tanggalHariIni())
            ->orderBy('jam_mulai')
            ->get();
    }

    /**
     * Antrean pesanan yang menunggu tindakan admin, urut FIFO dan
     * dinomori lintas halaman (`antrean`).
     */
    private function pesananMasuk(Request $request): LengthAwarePaginator
    {
        return Pesanan::with(['pelanggan', 'mobil', 'slot', 'detailLayanan.layanan'])
            ->where('status', Pesanan::STATUS_MENUNGGU)
            ->orderBy('waktu_pesan')
            ->orderBy('id_pesanan')
            ->paginate(self::ANTREAN_PER_HALAMAN, ['*'], 'antrean')
            ->appends($request->query());
    }

    /**
     * Mekanik aktif, dengan jumlah tugas yang belum selesai (pembantu yang
     * sudah dilepas tidak dihitung).
     */
    private function daftarMekanik(): Collection
    {
        return Mekanik::with('keahlian')
            ->withCount(['pengerjaan as tugas_berjalan' => fn ($query) => $query->tugasBerjalan()])
            ->where('aktif', true)
            ->orderBy('nama')
            ->get();
    }
}
