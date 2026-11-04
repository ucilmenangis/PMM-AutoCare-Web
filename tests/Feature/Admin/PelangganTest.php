<?php

namespace Tests\Feature\Admin;

use App\Models\Mobil;
use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Halaman Pelanggan: kelola informasi akun pelanggan (lihat, ubah, hapus).
 * Akun hanya dibuat pelanggan sendiri dari aplikasi; mobil hanya ditampilkan.
 */
class PelangganTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Pelanggan $siti;

    private Mobil $mobil;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->siti = User::factory()->pelanggan()->create([
            'name' => 'Siti Aminah',
            'email' => 'siti@example.com',
            'no_hp' => '081298765432',
        ])->pelanggan;
        $this->mobil = Mobil::create([
            'id_pelanggan' => $this->siti->id_pelanggan,
            'plat_nomor' => 'N 4321 EF',
            'merk' => 'Daihatsu',
            'tipe' => 'Xenia',
            'tahun' => 2016,
        ]);
    }

    /** @param  array<string, mixed>  $ganti */
    private function ubah(array $ganti = [], ?User $sebagai = null): TestResponse
    {
        return $this->actingAs($sebagai ?? $this->admin)->putJson("/admin/pelanggan/{$this->siti->id_pelanggan}", [
            'nama' => 'Siti Aminah Putri',
            'email' => 'siti.putri@example.com',
            'no_hp' => '0812 9876 5400',
            'alamat' => 'Jl. Anggrek No. 3, Malang',
            ...$ganti,
        ]);
    }

    private function hapus(Pelanggan $pelanggan, ?User $sebagai = null): TestResponse
    {
        return $this->actingAs($sebagai ?? $this->admin)->deleteJson("/admin/pelanggan/{$pelanggan->id_pelanggan}");
    }

    private function pesanan(string $status): Pesanan
    {
        return Pesanan::create([
            'kode_pesanan' => 'PMM-20261101-'.str_pad((string) (Pesanan::count() + 1), 3, '0', STR_PAD_LEFT),
            'id_pelanggan' => $this->siti->id_pelanggan,
            'id_mobil' => $this->mobil->id_mobil,
            'keluhan' => 'Rem bunyi saat berhenti.',
            'status' => $status,
            'total_biaya' => 0,
            'waktu_pesan' => now(),
        ]);
    }

    public function test_admin_mencari_pelanggan_lewat_plat(): void
    {
        User::factory()->pelanggan()->create(['name' => 'Dewi Lestari']);

        $this->actingAs($this->admin)
            ->get('/admin/pelanggan?q=4321')
            ->assertOk()
            ->assertSee('N 4321 EF')
            ->assertViewHas('pelanggan', fn ($daftar) => $daftar->pluck('nama')->all() === ['Siti Aminah']);
    }

    public function test_daftar_pelanggan_dibagi_per_halaman(): void
    {
        foreach (range(1, 16) as $i) {
            User::factory()->pelanggan()->create(['name' => sprintf('Pelanggan Uji %02d', $i)]);
        }

        $this->actingAs($this->admin)
            ->get('/admin/pelanggan?q=Pelanggan Uji')
            ->assertOk()
            ->assertViewHas('pelanggan', fn ($daftar) => $daftar->count() === 15 && $daftar->total() === 16);
    }

    public function test_ubah_menyimpan_info_akun_di_tabel_user_dan_pelanggan(): void
    {
        $this->ubah()->assertOk()->assertJsonPath('status', 'success');

        $siti = $this->siti->fresh('user');
        $this->assertSame('Siti Aminah Putri', $siti->nama);
        $this->assertSame('081298765400', $siti->no_hp);
        $this->assertSame('Jl. Anggrek No. 3, Malang', $siti->alamat);
        $this->assertSame('Siti Aminah Putri', $siti->user->name);
        $this->assertSame('siti.putri@example.com', $siti->user->email);
        $this->assertSame('081298765400', $siti->user->no_hp);
    }

    public function test_ubah_menolak_email_milik_akun_lain_dan_isian_tidak_wajar(): void
    {
        User::factory()->pelanggan()->create(['email' => 'dewi@example.com']);

        $this->ubah(['email' => 'dewi@example.com'])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->ubah(['no_hp' => '0812abc'])->assertStatus(422)->assertJsonValidationErrors('no_hp');
        $this->ubah(['nama' => '<script>'])->assertStatus(422)->assertJsonValidationErrors('nama');

        $this->assertSame('Siti Aminah', $this->siti->fresh()->nama);
    }

    public function test_ubah_tanpa_mengganti_email_tetap_bisa(): void
    {
        $this->ubah(['email' => 'siti@example.com'])->assertOk();
    }

    public function test_admin_mengisi_password_baru_untuk_pelanggan_yang_lupa(): void
    {
        $this->siti->user->createToken('mobile');

        $this->ubah(['password' => 'barubaru123'])->assertOk();

        $user = $this->siti->user->fresh();
        $this->assertTrue(Hash::check('barubaru123', $user->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_password_kosong_tidak_mengganti_password_lama(): void
    {
        $lama = $this->siti->user->password;
        $this->siti->user->createToken('mobile');

        $this->ubah(['password' => ''])->assertOk();

        $this->assertSame($lama, $this->siti->user->fresh()->password);
        $this->assertSame(1, $this->siti->user->tokens()->count());
    }

    public function test_password_baru_terlalu_pendek_ditolak(): void
    {
        $lama = $this->siti->user->password;

        $this->ubah(['password' => 'pendek'])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->assertSame($lama, $this->siti->user->fresh()->password);
    }

    public function test_hapus_akun_tanpa_pesanan_ikut_menghapus_mobil_dan_sesi(): void
    {
        $this->siti->user->createToken('mobile');
        $idUser = $this->siti->id_user;

        $this->hapus($this->siti)->assertOk()->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('tb_user', ['id_user' => $idUser]);
        $this->assertDatabaseMissing('tb_pelanggan', ['id_pelanggan' => $this->siti->id_pelanggan]);
        $this->assertDatabaseMissing('tb_mobil', ['id_mobil' => $this->mobil->id_mobil]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $idUser]);
    }

    public function test_hapus_akun_yang_punya_riwayat_pesanan_ditolak(): void
    {
        $this->pesanan(Pesanan::STATUS_SELESAI);

        $this->hapus($this->siti)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Siti Aminah sudah punya 1 riwayat pesanan, jadi akunnya tidak bisa dihapus. Riwayat servis dan nota tetap harus tersimpan.');

        $this->assertDatabaseHas('tb_pelanggan', ['id_pelanggan' => $this->siti->id_pelanggan]);
    }

    public function test_pemilik_hanya_melihat(): void
    {
        $pemilik = User::factory()->pemilik()->create();

        $this->actingAs($pemilik)->get('/admin/pelanggan')->assertOk()->assertDontSee('btn-edit-pelanggan');
        $this->ubah([], $pemilik)->assertForbidden();
        $this->hapus($this->siti, $pemilik)->assertForbidden();
        $this->assertSame('Siti Aminah', $this->siti->fresh()->nama);
    }

    public function test_plat_milik_akun_lain_dan_akun_sendiri_diberi_pesan_berbeda(): void
    {
        $dewi = User::factory()->pelanggan()->create();

        $this->actingAs($dewi, 'sanctum')
            ->postJson('/api/v1/mobil', ['plat_nomor' => 'n4321ef', 'merk' => 'Daihatsu', 'tipe' => 'Xenia', 'tahun' => 2016])
            ->assertStatus(422)
            ->assertJsonPath('data.errors.plat_nomor.0', 'Plat N 4321 EF sudah terdaftar di akun pelanggan lain. Periksa kembali plat nomornya.');

        $this->actingAs($this->siti->user, 'sanctum')
            ->postJson('/api/v1/mobil', ['plat_nomor' => 'N 4321 EF', 'merk' => 'Daihatsu', 'tipe' => 'Xenia', 'tahun' => 2016])
            ->assertStatus(422)
            ->assertJsonPath('data.errors.plat_nomor.0', 'Plat N 4321 EF sudah ada di Mobil Saya.');
    }
}
