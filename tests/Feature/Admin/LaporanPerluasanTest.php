<?php

namespace Tests\Feature\Admin;

use App\Models\Mekanik;
use App\Models\Mobil;
use App\Models\Pemasok;
use App\Models\Pembelian;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use App\Models\Sparepart;
use App\Models\User;
use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Perhitungan stok/pemakaian sparepart dan kinerja per mekanik untuk laporan
 * PDF. Semua angka diambil lewat ReportService, tanpa merender PDF.
 */
class LaporanPerluasanTest extends TestCase
{
    use RefreshDatabase;

    private ReportService $service;

    private Pesanan $pesanan;

    private int $urutBeli = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-09-30 05:00:00', 'UTC'));

        $this->service = app(ReportService::class);

        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'plat_nomor' => 'N 1234 AB',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2020,
        ]);

        $this->pesanan = Pesanan::create([
            'kode_pesanan' => 'PMM-20260910-001',
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'status' => Pesanan::STATUS_SELESAI,
            'total_biaya' => 125000,
            'keluhan' => 'Mesin bergetar saat idle',
            'waktu_pesan' => '2026-09-10 03:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pemakaian_hanya_dari_detail_disetujui(): void
    {
        $sparepart = Sparepart::create([
            'nama' => 'Busi',
            'satuan' => 'buah',
            'harga' => 25000,
            'stok' => 20,
            'stok_minimal' => 5,
        ]);

        $this->detailSparepart($sparepart, 3, 75000, 'disetujui', '2026-09-11 03:00:00');
        $this->detailSparepart($sparepart, 5, 125000, 'menunggu', '2026-09-11 03:00:00');
        $this->detailSparepart($sparepart, 10, 250000, 'ditolak', '2026-09-11 03:00:00');

        $stok = $this->service->stokSparepart($this->rentangSeptember());

        $this->assertSame(3, $stok['ringkasan']['unit_terpakai']);
        $this->assertSame(75000.0, $stok['ringkasan']['nilai_pemakaian']);
        $this->assertSame(3, $stok['pemakaian'][0]['jumlah_terpakai']);
        $this->assertSame(20, $stok['pemakaian'][0]['stok']);
    }

    public function test_status_stok_habis_menipis_dan_aman(): void
    {
        Sparepart::create(['nama' => 'Filter Oli', 'satuan' => 'buah', 'harga' => 30000, 'stok' => 0, 'stok_minimal' => 2]);
        Sparepart::create(['nama' => 'Kampas Rem', 'satuan' => 'set', 'harga' => 90000, 'stok' => 2, 'stok_minimal' => 5]);
        Sparepart::create(['nama' => 'Oli Mesin', 'satuan' => 'liter', 'harga' => 60000, 'stok' => 10, 'stok_minimal' => 2]);

        $stok = $this->service->stokSparepart($this->rentangSeptember());

        $this->assertSame(3, $stok['ringkasan']['total_item']);
        $this->assertSame(1, $stok['ringkasan']['stok_habis']);
        $this->assertSame(1, $stok['ringkasan']['stok_menipis']);

        $nama = array_column($stok['stok_kritis'], 'nama');
        $this->assertContains('Filter Oli', $nama);
        $this->assertContains('Kampas Rem', $nama);
        $this->assertNotContains('Oli Mesin', $nama);

        $status = array_column($stok['stok_kritis'], 'status', 'nama');
        $this->assertSame('habis', $status['Filter Oli']);
        $this->assertSame('menipis', $status['Kampas Rem']);
    }

    public function test_pemakaian_di_luar_rentang_tidak_dihitung(): void
    {
        $sparepart = Sparepart::create(['nama' => 'Busi', 'satuan' => 'buah', 'harga' => 25000, 'stok' => 20, 'stok_minimal' => 5]);
        $this->detailSparepart($sparepart, 4, 100000, 'disetujui', '2026-08-01 03:00:00');

        $stok = $this->service->stokSparepart($this->rentangSeptember());

        $this->assertSame(0, $stok['ringkasan']['unit_terpakai']);
        $this->assertSame([], $stok['pemakaian']);
    }

    public function test_satu_pesanan_tim_dihitung_untuk_setiap_mekanik(): void
    {
        $andi = Mekanik::create(['nama' => 'Andi Wijaya']);
        $joko = Mekanik::create(['nama' => 'Joko Susilo']);

        $this->pengerjaan($andi, '2026-09-10 04:00:00', '2026-09-10 06:00:00', Pengerjaan::PERAN_PENANGGUNG_JAWAB);
        $this->pengerjaan($joko, '2026-09-10 04:00:00', '2026-09-10 05:00:00', Pengerjaan::PERAN_PEMBANTU);

        $kinerja = $this->service->kinerjaMekanik($this->rentangSeptember());

        $this->assertSame(2, $kinerja['ringkasan']['total_penugasan']);
        $this->assertSame(1, $kinerja['ringkasan']['total_pesanan_unik']);

        $perNama = collect($kinerja['daftar'])->keyBy('nama');
        $this->assertSame(1, $perNama['Andi Wijaya']['jumlah_pesanan']);
        $this->assertSame(1, $perNama['Joko Susilo']['jumlah_pesanan']);
        $this->assertSame(1, $perNama['Andi Wijaya']['sebagai_penanggung_jawab']);
        $this->assertSame(0, $perNama['Joko Susilo']['sebagai_penanggung_jawab']);
    }

    public function test_mekanik_soft_delete_tetap_muncul(): void
    {
        $mekanik = Mekanik::create(['nama' => 'Andi Wijaya']);
        $this->pengerjaan($mekanik, '2026-09-10 04:00:00', '2026-09-10 06:00:00');
        $mekanik->delete();

        $kinerja = $this->service->kinerjaMekanik($this->rentangSeptember());

        $this->assertCount(1, $kinerja['daftar']);
        $this->assertTrue($kinerja['daftar'][0]['dihapus']);
    }

    public function test_durasi_memakai_waktu_selesai_atau_dilepas(): void
    {
        $selesai = Mekanik::create(['nama' => 'Andi Wijaya']);
        $dilepas = Mekanik::create(['nama' => 'Joko Susilo']);
        $berjalan = Mekanik::create(['nama' => 'Rudi Hartono']);

        $this->pengerjaan($selesai, '2026-09-10 08:00:00', '2026-09-10 10:00:00');
        Pengerjaan::create([
            'id_pesanan' => $this->pesanan->id_pesanan,
            'id_mekanik' => $dilepas->id_mekanik,
            'waktu_mulai' => '2026-09-10 08:00:00',
            'dilepas_at' => '2026-09-10 09:00:00',
        ]);
        $this->pengerjaan($berjalan, '2026-09-10 08:00:00', null);

        $perNama = collect($this->service->kinerjaMekanik($this->rentangSeptember())['daftar'])->keyBy('nama');

        $this->assertSame(120, $perNama['Andi Wijaya']['total_menit']);
        $this->assertSame(60, $perNama['Joko Susilo']['total_menit']);
        $this->assertSame(0, $perNama['Rudi Hartono']['total_menit']);
        $this->assertSame(1, $perNama['Rudi Hartono']['sedang_berjalan']);
    }

    public function test_pengerjaan_tanpa_waktu_mulai_diabaikan(): void
    {
        $mekanik = Mekanik::create(['nama' => 'Andi Wijaya']);

        $this->pengerjaan($mekanik, null, null);

        $kinerja = $this->service->kinerjaMekanik($this->rentangSeptember());

        $this->assertSame([], $kinerja['daftar']);
        $this->assertSame(0, $kinerja['ringkasan']['total_penugasan']);
    }

    public function test_kinerja_mengabaikan_pengerjaan_di_luar_rentang(): void
    {
        $mekanik = Mekanik::create(['nama' => 'Andi Wijaya']);

        $this->pengerjaan($mekanik, '2026-08-01 04:00:00', '2026-08-01 06:00:00');

        $kinerja = $this->service->kinerjaMekanik($this->rentangSeptember());

        $this->assertSame([], $kinerja['daftar']);
    }

    public function test_rekap_pembelian_memisahkan_tunai_dan_utang(): void
    {
        $pemasok = Pemasok::create(['nama' => 'Toko Oli Jaya', 'aktif' => true]);

        $this->pembelian($pemasok, 100000, Pembelian::STATUS_TUNAI, '2026-09-05');
        $this->pembelian($pemasok, 50000, Pembelian::STATUS_UTANG, '2026-09-06');
        $this->pembelian($pemasok, 70000, Pembelian::STATUS_TUNAI, '2026-09-07', dibatalkan: true);

        $rekap = $this->service->pembelian($this->rentangSeptember());

        $this->assertSame(2, $rekap['ringkasan']['jumlah_nota']);
        $this->assertSame(150000.0, $rekap['ringkasan']['total']);
        $this->assertSame(100000.0, $rekap['ringkasan']['tunai']);
        $this->assertSame(50000.0, $rekap['ringkasan']['utang']);
        $this->assertSame(50000.0, $rekap['ringkasan']['utang_belum_lunas']);
        $this->assertSame('Toko Oli Jaya', $rekap['per_pemasok'][0]['nama']);
    }

    public function test_nilai_persediaan_dipisah_modal_dan_jual(): void
    {
        Sparepart::create([
            'nama' => 'Busi Iridium',
            'satuan' => 'pcs',
            'harga' => 75000,
            'harga_beli' => 15000,
            'stok' => 10,
            'stok_minimal' => 5,
        ]);

        $stok = $this->service->stokSparepart($this->rentangSeptember());

        $this->assertSame(150000.0, $stok['ringkasan']['nilai_modal']);
        $this->assertSame(750000.0, $stok['ringkasan']['nilai_jual']);
    }

    /**
     * @return array<string, mixed>
     */
    private function rentangSeptember(): array
    {
        return $this->service->rentang('2026-09-01', '2026-09-30');
    }

    private function pembelian(Pemasok $pemasok, float $total, string $status, string $tanggal, bool $dibatalkan = false): Pembelian
    {
        $this->urutBeli++;

        return Pembelian::create([
            'kode_pembelian' => 'PBL-'.str_replace('-', '', $tanggal).'-'.str_pad((string) $this->urutBeli, 3, '0', STR_PAD_LEFT),
            'id_pemasok' => $pemasok->id_pemasok,
            'tanggal' => $tanggal,
            'status_bayar' => $status,
            'jatuh_tempo' => $status === Pembelian::STATUS_UTANG ? '2026-09-20' : null,
            'total' => $total,
            'dibatalkan_at' => $dibatalkan ? '2026-09-08 03:00:00' : null,
            'alasan_batal' => $dibatalkan ? 'Salah input nota' : null,
        ]);
    }

    private function detailSparepart(
        Sparepart $sparepart,
        int $jumlah,
        float $subtotal,
        string $status,
        string $createdAt,
    ): void {
        // `created_at` tidak fillable; insert langsung agar tanggal pemakaian bisa diatur.
        DB::table('tb_detail_sparepart')->insert([
            'id_pesanan' => $this->pesanan->id_pesanan,
            'id_sparepart' => $sparepart->id_sparepart,
            'jumlah' => $jumlah,
            'harga' => $sparepart->harga,
            'subtotal' => $subtotal,
            'status_persetujuan' => $status,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function pengerjaan(
        Mekanik $mekanik,
        ?string $mulai,
        ?string $selesai,
        string $peran = Pengerjaan::PERAN_PENANGGUNG_JAWAB,
    ): void {
        Pengerjaan::create([
            'id_pesanan' => $this->pesanan->id_pesanan,
            'id_mekanik' => $mekanik->id_mekanik,
            'peran' => $peran,
            'waktu_mulai' => $mulai,
            'waktu_selesai' => $selesai,
        ]);
    }
}
