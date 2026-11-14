<?php

namespace Tests\Feature\Deadline;

use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\User;

/**
 * Batas akses antar-role (PRD fitur deadline § 8.1, § 11.1).
 *
 * Aplikasi hanya untuk pelanggan. Token admin atau pemilik yang masih ada
 * tetap tidak boleh memakai endpoint aplikasi, karena endpoint itu
 * mengasumsikan profil pelanggan ada.
 */
class DeadlineAksesTest extends DeadlineTestCase
{
    public function test_admin_tidak_dapat_memakai_endpoint_mobile(): void
    {
        $this->withHeaders($this->sebagai('admin'))
            ->getJson('/api/v1/profil')
            ->assertStatus(403)
            ->assertJsonPath('data.kode', 'FORBIDDEN');
    }

    public function test_pemilik_tidak_dapat_memakai_endpoint_mobile(): void
    {
        $this->withHeaders($this->sebagai('pemilik'))
            ->getJson('/api/v1/pesanan')
            ->assertStatus(403)
            ->assertJsonPath('data.kode', 'FORBIDDEN');
    }

    public function test_admin_tidak_dapat_membuat_pesanan_lewat_endpoint_mobile(): void
    {
        $this->withHeaders($this->sebagai('admin'))
            ->postJson('/api/v1/pesanan', [
                'id_mobil' => 1,
                'id_slot' => 1,
                'keluhan' => 'Percobaan admin.',
                'detail_layanan' => [['id_layanan' => 1, 'jumlah' => 1]],
            ])
            ->assertStatus(403);
    }

    public function test_pelanggan_tetap_dapat_memakai_endpoint_mobile(): void
    {
        $this->withHeaders($this->sebagai('pelanggan'))
            ->getJson('/api/v1/profil')
            ->assertOk()
            ->assertJsonPath('message', 'Profil berhasil dimuat');
    }

    public function test_logout_tersedia_untuk_semua_role(): void
    {
        $token = $this->admin->createToken('uji-logout')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logout berhasil');
    }

    /**
     * PRD § 8.1: pelanggan hanya membaca data miliknya sendiri.
     */
    public function test_pelanggan_tidak_dapat_melihat_deadline_pesanan_orang_lain(): void
    {
        // Pesanan milik pelanggan lain, lengkap dengan deadline.
        $lain = User::factory()->pelanggan()->create(['email' => 'siti@example.com']);

        $mobilLain = Mobil::create([
            'id_pelanggan' => $lain->pelanggan->id_pelanggan,
            'plat_nomor' => 'N 9999 ZZ',
            'merk' => 'Honda',
            'tipe' => 'Brio',
            'tahun' => 2020,
        ]);

        $pesananLain = Pesanan::create([
            'kode_pesanan' => 'PMM-20260924-999',
            'id_pelanggan' => $lain->pelanggan->id_pelanggan,
            'id_mobil' => $mobilLain->id_mobil,
            'keluhan' => 'Keluhan pelanggan lain.',
            'status' => Pesanan::STATUS_DITERIMA,
            'total_biaya' => 100000,
            'waktu_pesan' => now(),
            'target_selesai_at' => now()->addHours(2),
            'red_threshold_minutes' => 30,
            'deadline_version' => 1,
        ]);

        // Budi mencoba membuka detail pesanan Siti → 403, bukan 404.
        $this->withHeaders($this->sebagai('pelanggan'))
            ->getJson("/api/v1/pesanan/{$pesananLain->id_pesanan}")
            ->assertStatus(403)
            ->assertJsonPath('data.kode', 'FORBIDDEN');
    }

    public function test_token_palsu_ditolak(): void
    {
        $this->withHeader('Authorization', 'Bearer token-palsu')
            ->getJson('/api/v1/profil')
            ->assertStatus(401)
            ->assertJsonPath('data.kode', 'UNAUTHENTICATED');
    }
}
