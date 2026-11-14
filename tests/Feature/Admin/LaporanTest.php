<?php

namespace Tests\Feature\Admin;

use App\Models\Mekanik;
use App\Models\MetodeBayar;
use App\Models\Mobil;
use App\Models\Pembayaran;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Halaman laporan owner di panel web: pendapatan dari pembayaran lunas
 * menurut tanggal bayar, produktivitas per pesanan, dan filter periode yang
 * ditolak tampil di halaman yang sama (tanpa redirect).
 */
class LaporanTest extends TestCase
{
    use RefreshDatabase;

    private User $pemilik;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-09-30 05:00:00', 'UTC'));

        $this->pemilik = User::factory()->pemilik()->create();
        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'plat_nomor' => 'N 1234 AB',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2020,
        ]);

        // Dipesan 10 Sep, dua mekanik mulai 10 Sep, dibayar transfer 12 Sep.
        $pesanan = Pesanan::create([
            'kode_pesanan' => 'PMM-20260910-001',
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'status' => Pesanan::STATUS_SELESAI,
            'total_biaya' => 125000,
            'keluhan' => 'Mesin bergetar saat idle',
            'waktu_pesan' => '2026-09-10 03:00:00',
        ]);

        foreach (['Andi Wijaya', 'Joko Susilo'] as $nama) {
            Pengerjaan::create([
                'id_pesanan' => $pesanan->id_pesanan,
                'id_mekanik' => Mekanik::create(['nama' => $nama])->id_mekanik,
                'waktu_mulai' => '2026-09-10 04:00:00',
                'waktu_selesai' => '2026-09-10 06:00:00',
            ]);
        }

        Pembayaran::create([
            'id_pesanan' => $pesanan->id_pesanan,
            'id_metode' => MetodeBayar::create(['nama_metode' => 'Transfer Bank BRI', 'jenis' => 'transfer'])->id_metode,
            'jumlah' => 125000,
            'status_bayar' => Pembayaran::STATUS_LUNAS,
            'waktu_bayar' => '2026-09-12 03:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pendapatan_dihitung_dari_pembayaran_pada_tanggal_bayar(): void
    {
        $this->actingAs($this->pemilik)
            ->get('/admin/laporan?mulai=2026-09-12&selesai=2026-09-12')
            ->assertOk()
            ->assertViewHas('transaksi', fn (array $t) => $t['ringkasan']['total_pendapatan'] === 125000.0
                && $t['ringkasan']['total_pesanan'] === 0)
            ->assertSee('Rp 125.000');

        $this->actingAs($this->pemilik)
            ->get('/admin/laporan?mulai=2026-09-10&selesai=2026-09-10')
            ->assertOk()
            ->assertViewHas('transaksi', fn (array $t) => $t['ringkasan']['total_pendapatan'] === 0.0
                && $t['ringkasan']['total_pesanan'] === 1);
    }

    public function test_produktivitas_menghitung_satu_pesanan_walau_dua_mekanik(): void
    {
        $this->actingAs($this->pemilik)
            ->get('/admin/laporan?mulai=2026-09-01&selesai=2026-09-30')
            ->assertOk()
            ->assertViewHas('produktivitas', fn (array $p) => $p['ringkasan']['total_pengerjaan'] === 1
                && $p['ringkasan']['pengerjaan_selesai'] === 1);
    }

    public function test_tabel_harian_hanya_berisi_hari_dengan_aktivitas(): void
    {
        $this->actingAs($this->pemilik)
            ->get('/admin/laporan?mulai=2026-09-01&selesai=2026-09-30')
            ->assertOk()
            ->assertViewHas('harian', fn (array $harian) => array_column($harian, 'tanggal') === ['2026-09-10', '2026-09-12']);

        $this->actingAs($this->pemilik)
            ->get('/admin/laporan?mulai=2026-09-20&selesai=2026-09-25')
            ->assertOk()
            ->assertViewHas('harian', [])
            ->assertSee('Belum ada pesanan, pengerjaan, atau pembayaran pada periode ini');
    }

    public function test_filter_tidak_valid_tampil_di_halaman_tanpa_redirect(): void
    {
        // Dibuka dua kali: dulu kunjungan kedua berputar redirect ke dirinya sendiri.
        foreach ([1, 2] as $_) {
            $this->actingAs($this->pemilik)
                ->get('/admin/laporan?mulai=2026-09-20&selesai=2026-09-10')
                ->assertOk()
                ->assertSee('Tanggal akhir harus sama atau setelah tanggal mulai.');
        }

        $this->actingAs($this->pemilik)
            ->get('/admin/laporan?mulai=2026-10-01')
            ->assertOk()
            ->assertSee('Tanggal mulai laporan tidak boleh di masa depan.');
    }

    public function test_rentang_366_hari_diterima_dan_367_ditolak(): void
    {
        $this->actingAs($this->pemilik)
            ->get('/admin/laporan?mulai=2025-09-30&selesai=2026-09-30')
            ->assertOk()
            ->assertDontSee('Rentang laporan maksimal 366 hari.')
            ->assertViewHas('rentang', fn (array $r) => $r['mulai'] === '2025-09-30');

        $this->actingAs($this->pemilik)
            ->get('/admin/laporan?mulai=2025-09-29&selesai=2026-09-30')
            ->assertOk()
            ->assertSee('Rentang laporan maksimal 366 hari.');
    }

    /** Pesanan batal, ditolak, atau selesai tapi belum dibayar bukan pendapatan. */
    public function test_pesanan_yang_belum_lunas_bukan_pendapatan(): void
    {
        $lunas = Pesanan::firstOrFail();
        foreach ([Pesanan::STATUS_DITOLAK, Pesanan::STATUS_DIBATALKAN, Pesanan::STATUS_SELESAI] as $i => $status) {
            Pesanan::create([
                'kode_pesanan' => 'PMM-20260912-00'.($i + 1),
                'id_pelanggan' => $lunas->id_pelanggan,
                'id_mobil' => $lunas->id_mobil,
                'status' => $status,
                'total_biaya' => 500000,
                'keluhan' => 'Tidak jadi diservis',
                'waktu_pesan' => '2026-09-12 04:00:00',
            ]);
        }

        $this->actingAs($this->pemilik)
            ->get('/admin/laporan?mulai=2026-09-12&selesai=2026-09-12')
            ->assertOk()
            ->assertViewHas('transaksi', fn (array $t) => $t['ringkasan']['total_pendapatan'] === 125000.0
                && $t['ringkasan']['total_pesanan'] === 3);
    }

    public function test_tanggal_mulai_kosong_berarti_awal_bulan(): void
    {
        $this->actingAs($this->pemilik)
            ->get('/admin/laporan?selesai=2026-09-01')
            ->assertOk()
            ->assertViewHas('rentang', fn (array $r) => $r['mulai'] === '2026-09-01' && $r['selesai'] === '2026-09-01');

        $this->actingAs($this->pemilik)
            ->get('/admin/laporan?selesai=2026-08-31')
            ->assertOk()
            ->assertSee('Tanggal akhir laporan harus sama atau setelah tanggal mulai efektif.');

        $this->actingAs($this->pemilik)
            ->get('/admin/laporan?selesai=2026-10-01')
            ->assertOk()
            ->assertSee('Tanggal akhir laporan tidak boleh di masa depan.');
    }
}
