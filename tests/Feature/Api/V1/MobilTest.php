<?php

namespace Tests\Feature\Api\V1;

use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Data mobil pelanggan (konsep_api.md § 3) — selalu di-scope ke pemiliknya.
 */
class MobilTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->pelanggan()->create();
    }

    private function buatMobil(User $user, string $plat = 'N 1234 AB'): Mobil
    {
        return Mobil::create([
            'id_pelanggan' => $user->pelanggan->id_pelanggan,
            'plat_nomor' => $plat,
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2018,
        ]);
    }

    public function test_pelanggan_melihat_daftar_mobilnya_sendiri(): void
    {
        $this->buatMobil($this->user, 'N 1234 AB');
        $this->buatMobil($this->user, 'N 5678 CD');

        // Mobil pelanggan lain tidak boleh muncul.
        $lain = User::factory()->pelanggan()->create();
        $this->buatMobil($lain, 'N 9999 ZZ');

        $this->actingAs($this->user)
            ->getJson('/api/v1/mobil')
            ->assertOk()
            ->assertJsonPath('message', 'Daftar mobil')
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data' => [['id', 'plat_nomor', 'merk', 'tipe', 'tahun']]]);
    }

    public function test_pelanggan_dapat_menambah_mobil(): void
    {
        $this->actingAs($this->user)
            ->postJson('/api/v1/mobil', [
                'plat_nomor' => 'N 9999 EF',
                'merk' => 'Suzuki',
                'tipe' => 'Ertiga',
                'tahun' => 2021,
            ])
            ->assertCreated()
            ->assertJsonPath('message', 'Mobil berhasil ditambahkan')
            ->assertJsonPath('data.plat_nomor', 'N 9999 EF')
            ->assertJsonPath('data.tahun', 2021);

        $this->assertDatabaseHas('tb_mobil', [
            'plat_nomor' => 'N 9999 EF',
            'id_pelanggan' => $this->user->pelanggan->id_pelanggan,
        ]);
    }

    public function test_pelanggan_dapat_mengubah_mobilnya(): void
    {
        $mobil = $this->buatMobil($this->user);

        $this->actingAs($this->user)
            ->putJson("/api/v1/mobil/{$mobil->id_mobil}", [
                'plat_nomor' => 'N 1234 AB',
                'merk' => 'Toyota',
                'tipe' => 'Avanza',
                'tahun' => 2022,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Mobil berhasil diperbarui')
            ->assertJsonPath('data.tahun', 2022);
    }

    public function test_mobil_tidak_ada_menghasilkan_not_found(): void
    {
        $this->actingAs($this->user)
            ->putJson('/api/v1/mobil/99999', [
                'plat_nomor' => 'N 1111 AA',
                'merk' => 'Toyota',
                'tipe' => 'Avanza',
                'tahun' => 2020,
            ])
            ->assertStatus(404)
            ->assertJsonPath('data.kode', 'NOT_FOUND');
    }

    public function test_mobil_milik_pelanggan_lain_menghasilkan_forbidden(): void
    {
        $lain = User::factory()->pelanggan()->create();
        $mobilLain = $this->buatMobil($lain, 'N 5555 YY');

        $this->actingAs($this->user)
            ->putJson("/api/v1/mobil/{$mobilLain->id_mobil}", [
                'plat_nomor' => 'N 5555 YY',
                'merk' => 'Honda',
                'tipe' => 'Brio',
                'tahun' => 2021,
            ])
            ->assertStatus(403)
            ->assertJsonPath('data.kode', 'FORBIDDEN');

        // Data tidak berubah.
        $this->assertSame('Toyota', $mobilLain->fresh()->merk);
    }

    public function test_tahun_tidak_valid_ditolak(): void
    {
        $this->actingAs($this->user)
            ->postJson('/api/v1/mobil', [
                'plat_nomor' => 'N 8888 QQ',
                'merk' => 'Suzuki',
                'tipe' => 'Ertiga',
                'tahun' => 1800,
            ])
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'UNPROCESSABLE_CONTENT');
    }

    private function pesananUntuk(Mobil $mobil, string $status): Pesanan
    {
        return Pesanan::create([
            'kode_pesanan' => 'PMM-20261101-'.str_pad((string) (Pesanan::count() + 1), 3, '0', STR_PAD_LEFT),
            'id_pelanggan' => $mobil->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'keluhan' => 'Mesin bergetar saat idling',
            'status' => $status,
            'total_biaya' => 0,
            'waktu_pesan' => now(),
        ]);
    }

    private function ubahMobil(Mobil $mobil, string $plat): TestResponse
    {
        return $this->actingAs($this->user)->putJson("/api/v1/mobil/{$mobil->id_mobil}", [
            'plat_nomor' => $plat,
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2020,
        ]);
    }

    public function test_plat_tidak_dapat_diubah_saat_mobil_punya_pesanan_aktif(): void
    {
        $mobil = $this->buatMobil($this->user);
        $this->pesananUntuk($mobil, Pesanan::STATUS_DIKERJAKAN);

        $this->ubahMobil($mobil, 'N 9999 ZZ')
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'MOBIL_SEDANG_DIPESAN');

        $this->assertSame('N 1234 AB', $mobil->fresh()->plat_nomor);
    }

    public function test_data_lain_tetap_dapat_diubah_saat_pesanan_aktif(): void
    {
        $mobil = $this->buatMobil($this->user);
        $this->pesananUntuk($mobil, Pesanan::STATUS_MENUNGGU);

        $this->ubahMobil($mobil, 'N 1234 AB')->assertOk()->assertJsonPath('data.tahun', 2020);
    }

    public function test_plat_dapat_diubah_setelah_pesanan_selesai(): void
    {
        $mobil = $this->buatMobil($this->user);
        $this->pesananUntuk($mobil, Pesanan::STATUS_SELESAI);

        $this->ubahMobil($mobil, 'N 9999 ZZ')->assertOk()->assertJsonPath('data.plat_nomor', 'N 9999 ZZ');
    }

    /** Nota dan riwayat lama tetap menampilkan plat saat servis, bukan plat baru. */
    public function test_plat_baru_tidak_mengubah_nota_dan_riwayat_lama(): void
    {
        $mobil = $this->buatMobil($this->user);
        $lama = $this->pesananUntuk($mobil, Pesanan::STATUS_SELESAI);

        $this->ubahMobil($mobil, 'N 9999 ZZ')->assertOk();

        $this->actingAs($this->user)->getJson("/api/v1/pesanan/{$lama->id_pesanan}/nota")
            ->assertOk()
            ->assertJsonPath('data.mobil.plat_nomor', 'N 1234 AB');
        $this->actingAs($this->user)->getJson("/api/v1/pesanan/{$lama->id_pesanan}")
            ->assertOk()
            ->assertJsonPath('data.mobil.plat_nomor', 'N 1234 AB')
            ->assertJsonPath('data.mobil.id', $mobil->id_mobil);
    }

    /** Pesanan yang masih berjalan ikut data mobil terbaru (merk dan tipe boleh diubah). */
    public function test_pesanan_aktif_ikut_data_mobil_terbaru(): void
    {
        $mobil = $this->buatMobil($this->user);
        $aktif = $this->pesananUntuk($mobil, Pesanan::STATUS_MENUNGGU);

        $this->actingAs($this->user)->putJson("/api/v1/mobil/{$mobil->id_mobil}", [
            'plat_nomor' => 'N 1234 AB', 'merk' => 'Daihatsu', 'tipe' => 'Xenia', 'tahun' => 2018,
        ])->assertOk();

        $this->actingAs($this->user)->getJson("/api/v1/pesanan/{$aktif->id_pesanan}")
            ->assertJsonPath('data.mobil.merk', 'Daihatsu')
            ->assertJsonPath('data.mobil.tipe', 'Xenia');
    }

    public function test_mobil_tanpa_pesanan_dapat_dihapus(): void
    {
        $mobil = $this->buatMobil($this->user);

        $this->actingAs($this->user)
            ->deleteJson("/api/v1/mobil/{$mobil->id_mobil}")
            ->assertOk()
            ->assertJsonPath('message', 'Mobil berhasil dihapus');

        $this->assertDatabaseMissing('tb_mobil', ['id_mobil' => $mobil->id_mobil]);
    }

    public function test_mobil_dengan_riwayat_pesanan_tidak_dapat_dihapus(): void
    {
        $mobil = $this->buatMobil($this->user);
        $pesanan = $this->pesananUntuk($mobil, Pesanan::STATUS_SELESAI);

        $this->actingAs($this->user)
            ->deleteJson("/api/v1/mobil/{$mobil->id_mobil}")
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'MOBIL_PUNYA_RIWAYAT');

        $this->assertDatabaseHas('tb_pesanan', ['id_pesanan' => $pesanan->id_pesanan]);
    }

    public function test_mobil_milik_pelanggan_lain_tidak_dapat_dihapus(): void
    {
        $mobilLain = $this->buatMobil(User::factory()->pelanggan()->create(), 'N 5555 YY');

        $this->actingAs($this->user)
            ->deleteJson("/api/v1/mobil/{$mobilLain->id_mobil}")
            ->assertStatus(403);

        $this->assertDatabaseHas('tb_mobil', ['id_mobil' => $mobilLain->id_mobil]);
    }
}
