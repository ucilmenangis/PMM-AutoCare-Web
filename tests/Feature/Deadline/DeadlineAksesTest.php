<?php

namespace Tests\Feature\Deadline;

use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\User;

/**
 * Batas akses antar-role (PRD fitur deadline § 8.1, § 11.1).
 *
 * Admin & pemilik kini dapat memperoleh token API (untuk endpoint
 * operasional), tetapi TIDAK boleh memakai endpoint aplikasi mobile —
 * endpoint tersebut mengasumsikan profil pelanggan ada.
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

    /**
     * PRD § 7.3: pelanggan tidak boleh menetapkan deadline lewat jalur admin.
     */
    public function test_pelanggan_ditolak_di_seluruh_endpoint_admin(): void
    {
        $this->withHeaders($this->sebagai('pelanggan'))
            ->getJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline")
            ->assertStatus(403);

        $this->withHeaders($this->sebagai('pelanggan'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => now()->addHours(2)->toIso8601String(),
            ])
            ->assertStatus(403);

        $this->withHeaders($this->sebagai('pelanggan'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(3)->toIso8601String(),
                'alasan' => 'Percobaan pelanggan mengubah deadline.',
                'expected_deadline_version' => 1,
            ])
            ->assertStatus(403);
    }

    public function test_token_palsu_ditolak(): void
    {
        $this->withHeader('Authorization', 'Bearer token-palsu')
            ->getJson('/api/v1/admin/pesanan/overdue')
            ->assertStatus(401)
            ->assertJsonPath('data.kode', 'UNAUTHENTICATED');
    }
}
