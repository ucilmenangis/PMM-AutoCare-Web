<?php

namespace Tests\Feature\Admin;

use App\Models\Mekanik;
use App\Models\Sparepart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pencegahan data master duplikat (mekanik & sparepart).
 *
 * Perbandingan dilakukan di lapisan VALIDASI (bukan lewat kolom tambahan di
 * database), memakai LOWER() sehingga "Andi Wijaya", "ANDI WIJAYA", dan
 * "  andi wijaya  " dianggap satu data. Skema tabel tetap sesuai konsep ERD.
 */
class DuplikatMasterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    private function payloadMekanik(array $ganti = []): array
    {
        return array_merge([
            'nama' => 'Andi Wijaya',
            'keahlian' => ['mesin'],
            'no_hp' => '081255500011',
        ], $ganti);
    }

    private function payloadSparepart(array $ganti = []): array
    {
        return array_merge([
            'nama' => 'Oli Mesin 5W-30',
            'satuan' => 'liter',
            'harga' => 85000,
            'stok' => 10,
            'stok_minimal' => 2,
        ], $ganti);
    }

    // ==================================================================
    // MEKANIK
    // ==================================================================

    public function test_mekanik_nama_identik_ditolak(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/mekanik', $this->payloadMekanik())->assertOk();

        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payloadMekanik())
            ->assertStatus(422)
            ->assertJsonPath('errors.nama.0', fn ($p) => str_contains($p, 'sudah terdaftar'));

        $this->assertDatabaseCount('tb_mekanik', 1);
    }

    /**
     * Inti laporan: kapitalisasi berbeda tetap dianggap duplikat.
     */
    public function test_mekanik_nama_beda_kapitalisasi_ditolak(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/mekanik', $this->payloadMekanik())->assertOk();

        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payloadMekanik(['nama' => 'ANDI WIJAYA']))
            ->assertStatus(422);
    }

    public function test_mekanik_nama_dengan_spasi_berlebih_ditolak(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/mekanik', $this->payloadMekanik())->assertOk();

        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payloadMekanik(['nama' => '   andi wijaya   ']))
            ->assertStatus(422);
    }

    /**
     * Nomor HP berbeda TIDAK menyelamatkan — keputusan produk: nama saja
     * yang jadi dasar pembandingan.
     */
    public function test_mekanik_nama_sama_no_hp_beda_tetap_ditolak(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/mekanik', $this->payloadMekanik())->assertOk();

        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payloadMekanik(['no_hp' => '089988887777']))
            ->assertStatus(422);
    }

    public function test_mekanik_nama_berbeda_diterima(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/mekanik', $this->payloadMekanik())->assertOk();

        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payloadMekanik(['nama' => 'Andi W']))
            ->assertOk();

        $this->assertDatabaseCount('tb_mekanik', 2);
    }

    /**
     * Menyimpan tanpa mengubah nama tidak boleh dianggap bentrok dengan diri
     * sendiri.
     */
    public function test_mekanik_edit_tanpa_ubah_nama_tetap_bisa_disimpan(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/mekanik', $this->payloadMekanik())->assertOk();
        $mekanik = Mekanik::firstOrFail();

        $this->actingAs($this->admin)
            ->putJson("/admin/mekanik/{$mekanik->id_mekanik}", [
                'nama' => 'Andi Wijaya',
                'keahlian' => ['kelistrikan'],
                'no_hp' => '081255500011',
                'aktif' => 1,
            ])
            ->assertOk();

        $this->assertSame(['kelistrikan'], $mekanik->fresh()->keahlian->pluck('keahlian')->all());
    }

    public function test_mekanik_edit_ke_nama_milik_mekanik_lain_ditolak(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/mekanik', $this->payloadMekanik())->assertOk();
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payloadMekanik(['nama' => 'Joko Susilo']))
            ->assertOk();

        $joko = Mekanik::where('nama', 'Joko Susilo')->firstOrFail();

        $this->actingAs($this->admin)
            ->putJson("/admin/mekanik/{$joko->id_mekanik}", [
                'nama' => 'andi wijaya',
                'keahlian' => ['mesin'],
                'no_hp' => '081255500022',
                'aktif' => 1,
            ])
            ->assertStatus(422);

        $this->assertSame('Joko Susilo', $joko->fresh()->nama);
    }

    /**
     * Sesuai keputusan produk: mekanik yang sudah dihapus (soft delete)
     * TIDAK menahan pemakaian ulang namanya.
     */
    public function test_nama_mekanik_boleh_dipakai_ulang_setelah_dihapus(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/mekanik', $this->payloadMekanik())->assertOk();
        $mekanik = Mekanik::firstOrFail();

        $this->actingAs($this->admin)
            ->deleteJson("/admin/mekanik/{$mekanik->id_mekanik}")
            ->assertOk();

        $this->assertSoftDeleted('tb_mekanik', ['id_mekanik' => $mekanik->id_mekanik]);

        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payloadMekanik(['nama' => 'ANDI WIJAYA']))
            ->assertOk();

        // Satu baris terhapus + satu baris aktif.
        $this->assertSame(2, Mekanik::withTrashed()->count());
        $this->assertSame(1, Mekanik::count());
    }

    // ==================================================================
    // SPAREPART
    // ==================================================================

    public function test_sparepart_nama_identik_ditolak(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/sparepart', $this->payloadSparepart())->assertOk();

        $this->actingAs($this->admin)
            ->postJson('/admin/sparepart', $this->payloadSparepart())
            ->assertStatus(422)
            ->assertJsonPath('errors.nama.0', fn ($p) => str_contains($p, 'sudah terdaftar'));

        $this->assertDatabaseCount('tb_sparepart', 1);
    }

    public function test_sparepart_nama_beda_kapitalisasi_ditolak(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/sparepart', $this->payloadSparepart())->assertOk();

        $this->actingAs($this->admin)
            ->postJson('/admin/sparepart', $this->payloadSparepart(['nama' => 'oli mesin 5w-30']))
            ->assertStatus(422);
    }

    public function test_sparepart_nama_dengan_spasi_berlebih_ditolak(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/sparepart', $this->payloadSparepart())->assertOk();

        $this->actingAs($this->admin)
            ->postJson('/admin/sparepart', $this->payloadSparepart(['nama' => '  Oli Mesin 5W-30  ']))
            ->assertStatus(422);
    }

    public function test_sparepart_nama_berbeda_diterima(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/sparepart', $this->payloadSparepart())->assertOk();

        $this->actingAs($this->admin)
            ->postJson('/admin/sparepart', $this->payloadSparepart(['nama' => 'Oli Mesin 5W-40']))
            ->assertOk();

        $this->assertDatabaseCount('tb_sparepart', 2);
    }

    public function test_sparepart_edit_tanpa_ubah_nama_tetap_bisa_disimpan(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/sparepart', $this->payloadSparepart())->assertOk();
        $sparepart = Sparepart::firstOrFail();

        $this->actingAs($this->admin)
            ->putJson("/admin/sparepart/{$sparepart->id_sparepart}", $this->payloadSparepart(['stok' => 25]))
            ->assertOk();

        // Stok diabaikan saat mengubah master; angkanya tetap.
        $this->assertSame(10, $sparepart->fresh()->stok);
    }

    public function test_sparepart_edit_ke_nama_milik_sparepart_lain_ditolak(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/sparepart', $this->payloadSparepart())->assertOk();
        $this->actingAs($this->admin)
            ->postJson('/admin/sparepart', $this->payloadSparepart(['nama' => 'Filter Udara']))
            ->assertOk();

        $filter = Sparepart::where('nama', 'Filter Udara')->firstOrFail();

        $this->actingAs($this->admin)
            ->putJson("/admin/sparepart/{$filter->id_sparepart}", $this->payloadSparepart(['nama' => 'OLI MESIN 5W-30']))
            ->assertStatus(422);

        $this->assertSame('Filter Udara', $filter->fresh()->nama);
    }

    // ==================================================================
    // Normalisasi nama
    // ==================================================================

    /**
     * `normalkanNama()` adalah satu-satunya tempat aturan normalisasi
     * ditulis; test ini mengunci perilakunya.
     */
    public function test_normalkan_nama_menyeragamkan_kapitalisasi_dan_spasi(): void
    {
        $this->assertSame('andi wijaya', Mekanik::normalkanNama('Andi Wijaya'));
        $this->assertSame('andi wijaya', Mekanik::normalkanNama('ANDI WIJAYA'));
        $this->assertSame('andi wijaya', Mekanik::normalkanNama('  andi wijaya  '));
        $this->assertSame('oli mesin 5w-30', Sparepart::normalkanNama('Oli Mesin 5W-30'));
    }
}
