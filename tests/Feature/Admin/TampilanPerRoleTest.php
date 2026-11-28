<?php

namespace Tests\Feature\Admin;

use App\Models\Mekanik;
use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\Sparepart;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pemilik hanya membaca panel, jadi tombol yang pasti ditolak middleware
 * admin.only tidak boleh tampil untuknya.
 */
class TampilanPerRoleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var array<string, array<int, string>>
     */
    private const TOMBOL_MUTASI = [
        'admin.slot.index' => ['btn-edit-slot'],
        'admin.mekanik.index' => ['btn-open-tambah-mekanik', 'btn-edit-mekanik', 'btn-toggle-mekanik', 'btn-hapus-mekanik'],
        'admin.sparepart.index' => ['btn-open-tambah-sparepart', 'btn-edit-sparepart', 'btn-hapus-sparepart'],
        'admin.dashboard' => ['btn-open-modal'],
        'admin.pesanan.index' => ['btn-open-modal', 'admin/pesanan/buat'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-09-30 03:00:00', 'UTC'));

        Mekanik::create(['nama' => 'Andi Mekanik', 'no_hp' => '081234567890']);
        Sparepart::create(['nama' => 'Busi Iridium', 'satuan' => 'pcs', 'harga' => 50000, 'stok' => 10, 'stok_minimal' => 2]);
        SlotJadwal::create([
            'tanggal' => '2026-10-01', 'jam_mulai' => '08:30', 'jam_selesai' => '10:30',
            'kapasitas' => 1, 'terisi' => 0, 'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->id_pelanggan, 'plat_nomor' => 'N 4242 RL',
            'merk' => 'Toyota', 'tipe' => 'Avanza', 'tahun' => 2018,
        ]);
        Pesanan::create([
            'kode_pesanan' => 'PMM-20260930-001', 'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil, 'keluhan' => 'Mesin kasar', 'status' => Pesanan::STATUS_MENUNGGU,
            'kanal_pesan' => Pesanan::KANAL_WEB, 'total_biaya' => 0, 'waktu_pesan' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pemilik_tidak_melihat_tombol_mutasi(): void
    {
        $pemilik = User::factory()->pemilik()->create();

        foreach (self::TOMBOL_MUTASI as $route => $tombol) {
            $halaman = $this->actingAs($pemilik)->get(route($route))->assertOk();

            foreach ($tombol as $penanda) {
                $halaman->assertDontSee($penanda, false);
            }
        }

        $detail = $this->actingAs($pemilik)->get(route('admin.pesanan.show', Pesanan::sole()))->assertOk();
        foreach (['btn-open-modal', 'btn-hapus-pesanan', '/ubah'] as $penanda) {
            $detail->assertDontSee($penanda, false);
        }
    }

    public function test_menu_laporan_hanya_tampil_untuk_pemilik(): void
    {
        $admin = User::factory()->admin()->create();
        $pemilik = User::factory()->pemilik()->create();

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('/admin/laporan', false);

        $this->actingAs($pemilik)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('/admin/laporan', false);
    }

    public function test_admin_tetap_melihat_tombol_mutasi(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (self::TOMBOL_MUTASI as $route => $tombol) {
            $halaman = $this->actingAs($admin)->get(route($route))->assertOk();

            foreach ($tombol as $penanda) {
                $halaman->assertSee($penanda, false);
            }
        }

        $this->actingAs($admin)->get(route('admin.pesanan.show', Pesanan::sole()))
            ->assertOk()
            ->assertSee('btn-open-modal', false)
            ->assertSee('btn-hapus-pesanan', false);
    }
}
