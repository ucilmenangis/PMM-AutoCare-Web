<?php

namespace Tests\Feature\Admin;

use App\Models\DetailSparepart;
use App\Models\Mekanik;
use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\Sparepart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CRUD mekanik dan sparepart dari panel admin, termasuk penjaga riwayat.
 */
class MasterDataCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $nomor = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    private function mekanik(bool $aktif = true): Mekanik
    {
        return Mekanik::buat(['nama' => 'Andi Wijaya', 'no_hp' => '081255500011', 'aktif' => $aktif], 'mesin');
    }

    private function pesanan(string $status): Pesanan
    {
        $this->nomor++;
        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'plat_nomor' => "N {$this->nomor}000 AB",
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2018,
        ]);

        return Pesanan::create([
            'kode_pesanan' => sprintf('PMM-20261101-%03d', $this->nomor),
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'keluhan' => 'Mesin bergetar saat idling',
            'status' => $status,
            'total_biaya' => 0,
            'waktu_pesan' => now(),
        ]);
    }

    private function tugaskan(Mekanik $mekanik, string $status): Pesanan
    {
        $pesanan = $this->pesanan($status);
        $pesanan->pengerjaan()->create(['id_mekanik' => $mekanik->id_mekanik, 'dicatat_oleh' => $this->admin->id_user]);

        return $pesanan;
    }

    private function sparepart(): Sparepart
    {
        return Sparepart::create(['nama' => 'Oli Mesin 5W-30', 'satuan' => 'liter', 'harga' => 85000, 'stok' => 10, 'stok_minimal' => 2]);
    }

    public function test_admin_menambah_mengubah_dan_menghapus_mekanik(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', ['nama' => 'Andi Wijaya', 'keahlian' => ['mesin'], 'no_hp' => '081255500011'])
            ->assertOk();
        $mekanik = Mekanik::firstOrFail();
        $this->assertTrue($mekanik->aktif);

        $this->actingAs($this->admin)
            ->putJson("/admin/mekanik/{$mekanik->id_mekanik}", [
                'nama' => 'Andi Wijaya', 'keahlian' => ['kelistrikan'], 'no_hp' => '081255500011', 'aktif' => true,
            ])
            ->assertOk();
        $this->assertSame(['kelistrikan'], $mekanik->fresh()->keahlian->pluck('keahlian')->all());

        $this->actingAs($this->admin)->deleteJson("/admin/mekanik/{$mekanik->id_mekanik}")->assertOk();
        $this->assertSoftDeleted('tb_mekanik', ['id_mekanik' => $mekanik->id_mekanik]);
    }

    public function test_mekanik_yang_bertugas_tidak_dapat_dinonaktifkan_atau_dihapus(): void
    {
        $mekanik = $this->mekanik();
        $this->tugaskan($mekanik, Pesanan::STATUS_DIKERJAKAN);

        $this->actingAs($this->admin)->patchJson("/admin/mekanik/{$mekanik->id_mekanik}/toggle")->assertStatus(422);
        $this->actingAs($this->admin)
            ->putJson("/admin/mekanik/{$mekanik->id_mekanik}", [
                'nama' => 'Andi Wijaya', 'keahlian' => ['mesin'], 'no_hp' => '081255500011', 'aktif' => false,
            ])
            ->assertStatus(422);
        $this->actingAs($this->admin)->deleteJson("/admin/mekanik/{$mekanik->id_mekanik}")->assertStatus(422);

        $this->assertTrue($mekanik->fresh()->aktif);
        $this->assertNotSoftDeleted('tb_mekanik', ['id_mekanik' => $mekanik->id_mekanik]);
    }

    public function test_mekanik_tanpa_tugas_berjalan_dapat_dinonaktifkan_dan_diaktifkan_lagi(): void
    {
        $mekanik = $this->mekanik();
        $this->tugaskan($mekanik, Pesanan::STATUS_SELESAI);

        $this->actingAs($this->admin)->patchJson("/admin/mekanik/{$mekanik->id_mekanik}/toggle")->assertOk();
        $this->assertFalse($mekanik->fresh()->aktif);

        $this->actingAs($this->admin)->patchJson("/admin/mekanik/{$mekanik->id_mekanik}/toggle")->assertOk();
        $this->assertTrue($mekanik->fresh()->aktif);
    }

    public function test_admin_menambah_mengubah_dan_menghapus_sparepart(): void
    {
        $data = ['nama' => 'Oli Mesin 5W-30', 'satuan' => 'liter', 'harga' => 85000, 'stok' => 10, 'stok_minimal' => 2];

        $this->actingAs($this->admin)->postJson('/admin/sparepart', $data)->assertOk();
        $sparepart = Sparepart::firstOrFail();

        $this->actingAs($this->admin)
            ->putJson("/admin/sparepart/{$sparepart->id_sparepart}", [...$data, 'harga' => 90000, 'stok' => 25])
            ->assertOk();
        // Stok tidak berubah dari form edit; perubahan stok lewat pembelian atau koreksi.
        $this->assertSame(10, $sparepart->fresh()->stok);
        $this->assertEquals(90000, $sparepart->fresh()->harga);

        $this->actingAs($this->admin)->deleteJson("/admin/sparepart/{$sparepart->id_sparepart}")->assertOk();
        $this->assertDatabaseMissing('tb_sparepart', ['id_sparepart' => $sparepart->id_sparepart]);
    }

    public function test_sparepart_yang_sudah_dipakai_tidak_dapat_dihapus(): void
    {
        $sparepart = $this->sparepart();
        DetailSparepart::create([
            'id_pesanan' => $this->pesanan(Pesanan::STATUS_SELESAI)->id_pesanan,
            'id_sparepart' => $sparepart->id_sparepart,
            'jumlah' => 1,
            'harga' => 85000,
            'subtotal' => 85000,
        ]);

        $this->actingAs($this->admin)->deleteJson("/admin/sparepart/{$sparepart->id_sparepart}")->assertStatus(422);
        $this->assertDatabaseHas('tb_sparepart', ['id_sparepart' => $sparepart->id_sparepart]);
    }

    public function test_pemilik_tidak_dapat_mengubah_master_data(): void
    {
        $pemilik = User::factory()->pemilik()->create();
        $mekanik = $this->mekanik();
        $sparepart = $this->sparepart();

        $this->actingAs($pemilik)->deleteJson("/admin/mekanik/{$mekanik->id_mekanik}")->assertForbidden();
        $this->actingAs($pemilik)->deleteJson("/admin/sparepart/{$sparepart->id_sparepart}")->assertForbidden();
    }

    public function test_daftar_sparepart_bisa_dicari_dan_dibagi_per_halaman(): void
    {
        foreach (range(1, 20) as $i) {
            Sparepart::create(['nama' => sprintf('Baut Roda %02d', $i), 'satuan' => 'pcs', 'harga' => 5000, 'stok' => 10, 'stok_minimal' => 1]);
        }
        Sparepart::create(['nama' => 'Kampas Rem Depan', 'satuan' => 'set', 'harga' => 250000, 'stok' => 4, 'stok_minimal' => 1]);

        $this->actingAs($this->admin)->get('/admin/sparepart')
            ->assertOk()
            ->assertSee('Baut Roda 01')
            ->assertDontSee('Kampas Rem Depan')
            ->assertSee('dari <strong>21</strong> sparepart', false);

        $this->actingAs($this->admin)->get('/admin/sparepart?page=2')->assertOk()->assertSee('Kampas Rem Depan');

        $this->actingAs($this->admin)->get('/admin/sparepart?q=kampas')
            ->assertOk()
            ->assertSee('Kampas Rem Depan')
            ->assertDontSee('Baut Roda 01');

        $this->actingAs($this->admin)->get('/admin/sparepart?q=tidakada')->assertOk()->assertSee('tidak ditemukan');
    }
}
