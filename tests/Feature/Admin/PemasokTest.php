<?php

namespace Tests\Feature\Admin;

use App\Models\Pemasok;
use App\Models\Pembelian;
use App\Models\User;
use Database\Seeders\PemasokSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Master pemasok: halaman, CRUD via JSON, dan penjagaan hapus bila sudah dipakai.
 */
class PemasokTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $pemilik;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->pemilik = User::factory()->pemilik()->create();
    }

    public function test_halaman_pemasok_menampilkan_tombol_tambah_untuk_admin(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.pemasok.index'))
            ->assertOk()
            ->assertSee('Master Pemasok')
            ->assertSee('Tambah Pemasok')
            ->assertSee('btn-open-tambah-pemasok', false);
    }

    public function test_pemilik_hanya_melihat_tanpa_tombol_tambah(): void
    {
        $this->actingAs($this->pemilik)
            ->get(route('admin.pemasok.index'))
            ->assertOk()
            ->assertSee('Master Pemasok')
            ->assertDontSee('btn-open-tambah-pemasok', false);
    }

    public function test_admin_menambah_pemasok(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.pemasok.store'), [
                'nama' => 'Toko Oli Jaya',
                'no_hp' => '081234567890',
                'alamat' => 'Jl. Raya Bekasi No. 45',
                'catatan' => 'Bisa tempo 7 hari',
                'aktif' => '1',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('tb_pemasok', [
            'nama' => 'Toko Oli Jaya',
            'aktif' => true,
        ]);
    }

    public function test_nama_pemasok_duplikat_ditolak(): void
    {
        Pemasok::create(['nama' => 'Toko Oli Jaya', 'aktif' => true]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.pemasok.store'), [
                'nama' => 'toko oli jaya',
                'aktif' => '1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('nama');
    }

    public function test_admin_mengubah_dan_menonaktifkan_pemasok(): void
    {
        $pemasok = Pemasok::create(['nama' => 'Toko Oli Jaya', 'aktif' => true]);

        $this->actingAs($this->admin)
            ->putJson(route('admin.pemasok.update', $pemasok), [
                'nama' => 'Toko Oli Jaya',
                'no_hp' => '081298765432',
                'aktif' => '0',
            ])
            ->assertOk();

        $segar = $pemasok->fresh();
        $this->assertFalse($segar->aktif);
        $this->assertSame('081298765432', $segar->no_hp);

        $this->actingAs($this->admin)
            ->patchJson(route('admin.pemasok.toggle', $pemasok))
            ->assertOk();

        $this->assertTrue($pemasok->fresh()->aktif);
    }

    public function test_pemasok_tanpa_pembelian_dapat_dihapus(): void
    {
        $pemasok = Pemasok::create(['nama' => 'Toko Sementara', 'aktif' => true]);

        $this->actingAs($this->admin)
            ->deleteJson(route('admin.pemasok.destroy', $pemasok))
            ->assertOk();

        $this->assertDatabaseMissing('tb_pemasok', ['id_pemasok' => $pemasok->id_pemasok]);
    }

    public function test_pemasok_yang_sudah_dipakai_tidak_dapat_dihapus(): void
    {
        $pemasok = Pemasok::create(['nama' => 'Toko Oli Jaya', 'aktif' => true]);
        Pembelian::create([
            'kode_pembelian' => 'PBL-20261201-001',
            'id_pemasok' => $pemasok->id_pemasok,
            'tanggal' => '2026-12-01',
            'status_bayar' => Pembelian::STATUS_TUNAI,
            'total' => 100000,
        ]);

        $this->actingAs($this->admin)
            ->deleteJson(route('admin.pemasok.destroy', $pemasok))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('tb_pemasok', ['id_pemasok' => $pemasok->id_pemasok]);
    }

    public function test_seeder_pemasok_idempoten_dan_mengisi_komisi(): void
    {
        $this->seed(PemasokSeeder::class);
        $this->seed(PemasokSeeder::class);

        $this->assertDatabaseCount('tb_pemasok', 5);
        $this->assertDatabaseHas('tb_pemasok', ['nama' => 'Toko Oli Jaya', 'komisi_persen' => 5]);
        $this->assertDatabaseHas('tb_pemasok', ['nama' => 'Distributor Aki Nusantara', 'komisi_persen' => 7]);
    }

    public function test_pemilik_tidak_dapat_menambah_pemasok(): void
    {
        $this->actingAs($this->pemilik)
            ->postJson(route('admin.pemasok.store'), [
                'nama' => 'Toko Baru',
                'aktif' => '1',
            ])
            ->assertForbidden();
    }
}
