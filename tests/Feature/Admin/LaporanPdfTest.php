<?php

namespace Tests\Feature\Admin;

use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\User;
use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Unduhan PDF laporan: nama file, tipe respons, batas 5 bulan, dan akses
 * pemilik saja. Isi angka diuji di LaporanTest dan LaporanPerluasanTest.
 */
class LaporanPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $pemilik;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-09-30 05:00:00', 'UTC'));

        $this->pemilik = User::factory()->pemilik()->create();
        $this->admin = User::factory()->admin()->create();

        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'plat_nomor' => 'N 1234 AB',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2020,
        ]);

        Pesanan::create([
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

    public function test_pemilik_mengunduh_pdf_dengan_nama_dan_tipe_benar(): void
    {
        $respons = $this->actingAs($this->pemilik)
            ->get('/admin/laporan/pdf?mulai=2026-09-01&selesai=2026-09-30');

        $respons->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $respons->headers->get('content-type'));
        $this->assertStringContainsString('attachment', (string) $respons->headers->get('content-disposition'));
        $this->assertStringContainsString('laporan-bengkel-20260901-20260930.pdf', (string) $respons->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $respons->getContent());
    }

    public function test_pdf_rentang_kosong_tetap_terbit(): void
    {
        $respons = $this->actingAs($this->pemilik)
            ->get('/admin/laporan/pdf?mulai=2026-01-01&selesai=2026-01-31');

        $respons->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $respons->getContent());
    }

    public function test_pdf_rentang_tidak_valid_redirect_ke_halaman_laporan(): void
    {
        $this->actingAs($this->pemilik)
            ->get('/admin/laporan/pdf?mulai=2026-09-20&selesai=2026-09-10')
            ->assertRedirect(route('admin.laporan.index', ['mulai' => '2026-09-20', 'selesai' => '2026-09-10']))
            ->assertSessionHasErrors('selesai');
    }

    public function test_pdf_rentang_lebih_dari_lima_bulan_ditolak(): void
    {
        $this->actingAs($this->pemilik)
            ->get('/admin/laporan/pdf?mulai=2026-04-01&selesai=2026-09-30')
            ->assertRedirect()
            ->assertSessionHasErrors('selesai');

        $this->actingAs($this->pemilik)
            ->get('/admin/laporan/pdf?mulai=2026-05-01&selesai=2026-09-30')
            ->assertOk();
    }

    public function test_admin_tidak_bisa_membuka_halaman_dan_pdf(): void
    {
        $this->actingAs($this->admin)->get('/admin/laporan')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/laporan/pdf')->assertForbidden();
    }

    public function test_tamu_diarahkan_ke_login_untuk_pdf(): void
    {
        $this->get('/admin/laporan/pdf?mulai=2026-09-01&selesai=2026-09-30')
            ->assertRedirect(route('auth.login'));
    }

    public function test_format_tanggal_rusak_tidak_menyebabkan_500(): void
    {
        $this->actingAs($this->pemilik)
            ->get('/admin/laporan?mulai=abc')
            ->assertOk()
            ->assertSee('Tanggal mulai harus berformat YYYY-MM-DD.');

        $this->actingAs($this->pemilik)
            ->get('/admin/laporan/pdf?mulai=abc')
            ->assertRedirect()
            ->assertSessionHasErrors('mulai');
    }

    public function test_view_pdf_memuat_semua_bagian(): void
    {
        $service = app(ReportService::class);
        $rentang = $service->rentang('2026-09-01', '2026-09-30');
        $transaksi = $service->transaksi($rentang);
        $produktivitas = $service->produktivitas($rentang);
        $rasioNonTunai = $service->rasioNonTunai($rentang);

        $this->view('laporan.pdf', [
            'transaksi' => $transaksi,
            'produktivitas' => $produktivitas,
            'rasioNonTunai' => $rasioNonTunai,
            'stok' => $service->stokSparepart($rentang),
            'pembelian' => $service->pembelian($rentang),
            'kinerja' => $service->kinerjaMekanik($rentang),
            'harian' => [],
            'rentang' => [
                'mulai' => $rentang['start']->toDateString(),
                'selesai' => $rentang['end']->toDateString(),
                'label' => '01 Sep 2026 sampai 30 Sep 2026',
            ],
            'dibuat_pada' => '30 Sep 2026 12:00',
            'dibuat_oleh' => 'Pemilik Bengkel',
        ])
            ->assertSee('Ringkasan')
            ->assertSee('Pesanan per Status')
            ->assertSee('Pembayaran per Jenis')
            ->assertSee('Rincian Harian')
            ->assertSee('Stok dan Pemakaian Sparepart')
            ->assertSee('Stok Kritis')
            ->assertSee('Pembelian Sparepart')
            ->assertSee('Kinerja Mekanik');
    }
}
