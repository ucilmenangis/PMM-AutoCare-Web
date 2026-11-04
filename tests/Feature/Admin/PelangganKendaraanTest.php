<?php

namespace Tests\Feature\Admin;

use App\Models\Mobil;
use App\Models\Pelanggan;
use App\Models\PemindahanMobil;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Halaman Pelanggan & Kendaraan: pindah pemilik mobil bekas (hanya data
 * mobil, riwayat dan nota tetap milik pemilik lama) dan reset password
 * pelanggan yang lupa, karena reset lewat email belum punya layanan pengirim.
 */
class PelangganKendaraanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Pelanggan $lama;

    private Pelanggan $baru;

    private Mobil $mobil;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->lama = User::factory()->pelanggan()->create(['name' => 'Siti Aminah'])->pelanggan;
        $this->baru = User::factory()->pelanggan()->create(['name' => 'Dewi Lestari'])->pelanggan;
        $this->mobil = Mobil::create([
            'id_pelanggan' => $this->lama->id_pelanggan,
            'plat_nomor' => 'N 4321 EF',
            'merk' => 'Daihatsu',
            'tipe' => 'Xenia',
            'tahun' => 2016,
        ]);
    }

    public function test_admin_mencari_pelanggan_lewat_plat(): void
    {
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

    public function test_mobil_bekas_pindah_ke_pemilik_baru_dengan_jejak(): void
    {
        $pesananLama = $this->pesanan(Pesanan::STATUS_SELESAI);

        $this->pindah()->assertOk()->assertJsonPath('status', 'success');

        $this->assertSame($this->baru->id_pelanggan, $this->mobil->fresh()->id_pelanggan);
        $jejak = PemindahanMobil::sole();
        $this->assertSame($this->lama->id_pelanggan, $jejak->id_pelanggan_lama);
        $this->assertSame($this->baru->id_pelanggan, $jejak->id_pelanggan_baru);
        $this->assertSame($this->admin->id_user, $jejak->dipindah_oleh);
        $this->assertSame('Dijual, STNK sudah dicek', $jejak->alasan);

        // Riwayat dan nota lama tetap milik pemilik lama, tidak terlihat pemilik baru.
        $this->assertSame($this->lama->id_pelanggan, $pesananLama->fresh()->id_pelanggan);
        $this->actingAs($this->lama->user, 'sanctum')
            ->getJson("/api/v1/pesanan/{$pesananLama->id_pesanan}/nota")
            ->assertOk();
        $this->actingAs($this->baru->user, 'sanctum')
            ->getJson("/api/v1/pesanan/{$pesananLama->id_pesanan}")
            ->assertForbidden();
        $this->actingAs($this->baru->user, 'sanctum')
            ->getJson('/api/v1/mobil')
            ->assertOk()
            ->assertJsonPath('data.0.plat_nomor', 'N 4321 EF');
        $this->actingAs($this->lama->user, 'sanctum')
            ->getJson('/api/v1/mobil')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_mobil_dengan_pesanan_aktif_tidak_bisa_dipindah(): void
    {
        $this->pesanan(Pesanan::STATUS_DITERIMA);

        $this->pindah()->assertStatus(422)->assertJsonValidationErrors('id_pelanggan_baru');

        $this->assertSame($this->lama->id_pelanggan, $this->mobil->fresh()->id_pelanggan);
        $this->assertSame(0, PemindahanMobil::count());
    }

    public function test_pindah_ke_pemilik_yang_sama_ditolak(): void
    {
        $this->pindah(['id_pelanggan_baru' => $this->lama->id_pelanggan])
            ->assertStatus(422)
            ->assertJsonValidationErrors('id_pelanggan_baru');
    }

    public function test_alasan_pindah_wajib_dan_tanpa_simbol(): void
    {
        $this->pindah(['alasan' => ''])->assertStatus(422)->assertJsonValidationErrors('alasan');
        $this->pindah(['alasan' => '<script>alert(1)</script>'])->assertStatus(422)->assertJsonValidationErrors('alasan');

        $this->assertSame($this->lama->id_pelanggan, $this->mobil->fresh()->id_pelanggan);
    }

    public function test_reset_password_memberi_password_sementara_dan_mencabut_sesi(): void
    {
        $user = $this->lama->user;
        $user->createToken('hp-lama');

        $response = $this->actingAs($this->admin)
            ->postJson("/admin/pelanggan/{$this->lama->id_pelanggan}/reset-password")
            ->assertOk();

        $sementara = $response->json('password_sementara');
        $this->assertIsString($sementara);
        $this->assertGreaterThanOrEqual(8, strlen($sementara));
        $user->refresh();
        $this->assertTrue(Hash::check($sementara, $user->password));
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_reset_password_hanya_untuk_pelanggan(): void
    {
        $this->assertNull($this->admin->pelanggan);

        $this->actingAs($this->admin)
            ->postJson('/admin/pelanggan/999999/reset-password')
            ->assertNotFound();
    }

    public function test_pemilik_hanya_melihat(): void
    {
        $pemilik = User::factory()->pemilik()->create();

        // Kolom Aksi tidak dirender sama sekali untuk peran baca-saja, jadi tidak
        // ada kolom kosong maupun tombol tindakan di tabel pelanggan. Tombol aksi
        // admin dibuktikan oleh tes pindah pemilik dan tes reset password.
        $this->actingAs($pemilik)->get('/admin/pelanggan')
            ->assertOk()
            ->assertDontSee('Pindah Pemilik')
            ->assertDontSee('Reset Password')
            ->assertDontSee('Aksi');

        $this->actingAs($pemilik)->postJson("/admin/mobil/{$this->mobil->id_mobil}/pindah", [
            'id_pelanggan_baru' => $this->baru->id_pelanggan,
            'alasan' => 'Dijual, STNK sudah dicek',
        ])->assertForbidden();
        $this->actingAs($pemilik)
            ->postJson("/admin/pelanggan/{$this->lama->id_pelanggan}/reset-password")
            ->assertForbidden();
    }

    public function test_plat_milik_akun_lain_memberi_jalan_pindah_pemilik(): void
    {
        $this->actingAs($this->baru->user, 'sanctum')
            ->postJson('/api/v1/mobil', ['plat_nomor' => 'n4321ef', 'merk' => 'Daihatsu', 'tipe' => 'Xenia', 'tahun' => 2016])
            ->assertStatus(422)
            ->assertJsonPath(
                'data.errors.plat_nomor.0',
                'Plat N 4321 EF terdaftar di akun lain. Kalau mobil ini sudah Anda beli, datang ke bengkel membawa STNK untuk pindah pemilik.',
            );

        $this->actingAs($this->lama->user, 'sanctum')
            ->postJson('/api/v1/mobil', ['plat_nomor' => 'N 4321 EF', 'merk' => 'Daihatsu', 'tipe' => 'Xenia', 'tahun' => 2016])
            ->assertStatus(422)
            ->assertJsonPath('data.errors.plat_nomor.0', 'Plat N 4321 EF sudah ada di Mobil Saya.');
    }

    /** @param  array<string, mixed>  $ganti */
    private function pindah(array $ganti = []): TestResponse
    {
        return $this->actingAs($this->admin)->postJson("/admin/mobil/{$this->mobil->id_mobil}/pindah", [
            'id_pelanggan_baru' => $this->baru->id_pelanggan,
            'alasan' => 'Dijual, STNK sudah dicek',
            ...$ganti,
        ]);
    }

    private function pesanan(string $status): Pesanan
    {
        return Pesanan::create([
            'kode_pesanan' => 'PMM-20261001-'.str_pad((string) (Pesanan::count() + 1), 3, '0', STR_PAD_LEFT),
            'id_pelanggan' => $this->lama->id_pelanggan,
            'id_mobil' => $this->mobil->id_mobil,
            'keluhan' => 'Rem bunyi saat berhenti.',
            'status' => $status,
            'total_biaya' => 0,
            'waktu_pesan' => now(),
        ]);
    }
}
