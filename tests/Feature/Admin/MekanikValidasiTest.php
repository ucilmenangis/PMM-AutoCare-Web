<?php

namespace Tests\Feature\Admin;

use App\Models\Mekanik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Validasi form master data mekanik di panel admin.
 *
 * Aturan tinggal di StoreMekanikRequest/UpdateMekanikRequest — memanggil
 * validate() di dalam controller tidak akan pernah dieksekusi karena
 * FormRequest menyelesaikan validasinya lebih dulu.
 */
class MekanikValidasiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $ganti = []): array
    {
        return array_merge([
            'nama' => 'Andi Wijaya',
            'spesialis' => 'mesin',
            'no_hp' => '081255500011',
        ], $ganti);
    }

    public function test_mekanik_valid_dapat_disimpan(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payload())
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('tb_mekanik', [
            'nama' => 'Andi Wijaya',
            'spesialis' => 'mesin',
            'no_hp' => '081255500011',
        ]);
    }

    public function test_nama_wajib_diisi(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payload(['nama' => '']))
            ->assertStatus(422)
            ->assertJsonPath('errors.nama.0', 'Field nama harus diisi!');
    }

    /**
     * `min:4` harus BERLAKU — bila validasi di controller yang menang,
     * aturan ini akan terlewat.
     */
    public function test_nama_terlalu_pendek_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payload(['nama' => 'Ab']))
            ->assertStatus(422)
            ->assertJsonPath('errors.nama.0', 'Nama mekanik minimal 4 karakter!');

        $this->assertDatabaseCount('tb_mekanik', 0);
    }

    public function test_nama_terlalu_panjang_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payload(['nama' => str_repeat('a', 41)]))
            ->assertStatus(422)
            ->assertJsonPath('errors.nama.0', 'Nama mekanik maksimal 40 karakter!');
    }

    /**
     * Nama yang hanya berisi spasi di-trim lebih dulu, lalu dianggap kosong.
     */
    public function test_nama_hanya_spasi_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payload(['nama' => '     ']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nama']);
    }

    public function test_spesialis_wajib_diisi(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payload(['spesialis' => '']))
            ->assertStatus(422)
            ->assertJsonPath('errors.spesialis.0', 'Field spesialis harus diisi!');
    }

    public function test_spesialis_terlalu_pendek_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payload(['spesialis' => 'ab']))
            ->assertStatus(422)
            ->assertJsonPath('errors.spesialis.0', 'Spesialis minimal 3 karakter!');
    }

    public function test_spesialis_terlalu_panjang_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payload(['spesialis' => str_repeat('a', 21)]))
            ->assertStatus(422)
            ->assertJsonPath('errors.spesialis.0', 'Spesialis maksimal 20 karakter!');
    }

    public function test_no_hp_wajib_diisi(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payload(['no_hp' => '']))
            ->assertStatus(422)
            ->assertJsonPath('errors.no_hp.0', 'Field nomor hp mekanik harus diisi!');
    }

    /**
     * `digits_between:10,13` menolak karakter non-angka — inilah alasan
     * regex terpisah tidak diperlukan.
     */
    public function test_no_hp_mengandung_huruf_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payload(['no_hp' => '0812555000aa']))
            ->assertStatus(422)
            ->assertJsonPath('errors.no_hp.0', 'Nomor HP harus berupa angka 10–13 digit!');
    }

    public function test_no_hp_terlalu_pendek_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payload(['no_hp' => '0812555']))
            ->assertStatus(422)
            ->assertJsonPath('errors.no_hp.0', 'Nomor HP harus berupa angka 10–13 digit!');
    }

    public function test_no_hp_terlalu_panjang_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payload(['no_hp' => '08125550001111']))
            ->assertStatus(422)
            ->assertJsonPath('errors.no_hp.0', 'Nomor HP harus berupa angka 10–13 digit!');
    }

    public function test_no_hp_13_digit_diterima(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', $this->payload(['no_hp' => '0812555000111']))
            ->assertOk();

        $this->assertDatabaseHas('tb_mekanik', ['no_hp' => '0812555000111']);
    }

    public function test_update_mekanik_memakai_aturan_yang_sama(): void
    {
        $mekanik = Mekanik::create([
            'nama' => 'Joko Susilo',
            'spesialis' => 'kelistrikan',
            'no_hp' => '081255500022',
            'aktif' => true,
        ]);

        $this->actingAs($this->admin)
            ->putJson("/admin/mekanik/{$mekanik->id_mekanik}", [
                'nama' => 'Jo',
                'spesialis' => 'kelistrikan',
                'no_hp' => '081255500022',
                'aktif' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.nama.0', 'Nama mekanik minimal 4 karakter!');

        $this->assertSame('Joko Susilo', $mekanik->fresh()->nama);
    }

    public function test_tamu_tidak_bisa_menambah_mekanik(): void
    {
        $this->post('/admin/mekanik', $this->payload())->assertRedirect('/login');
    }
}
