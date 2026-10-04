<?php

namespace Tests\Feature\Deadline;

use App\Models\JadwalPesanan;
use App\Models\Pesanan;
use App\Services\DeadlineService;

/**
 * Penetapan deadline servis (PRD fitur deadline § 4.1, § 6.1, § 7.3).
 */
class DeadlineSetTest extends DeadlineTestCase
{
    public function test_admin_dapat_menetapkan_deadline(): void
    {
        $response = $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => now()->addHours(3)->toIso8601String(),
                'red_threshold_minutes' => 30,
            ]);

        $response->assertCreated()
            ->assertJsonPath('message', 'Deadline servis ditetapkan')
            ->assertJsonPath('data.deadline_version', 1)
            ->assertJsonPath('data.state', DeadlineService::STATE_PENDING)
            ->assertJsonStructure(['data' => [
                'id_pesanan', 'kode_pesanan', 'deadline_version',
                'target_selesai_at', 'red_threshold_at', 'red_threshold_minutes', 'state',
            ]]);

        $this->pesanan->refresh();
        $this->assertSame(1, $this->pesanan->deadline_version);
        $this->assertNotNull($this->pesanan->target_selesai_at);
        $this->assertSame(30, $this->pesanan->red_threshold_minutes);

        // Versi pertama tercatat sebagai `initial`.
        $this->assertDatabaseHas('tb_jadwal_pesanan', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'versi' => 1,
            'jenis_perubahan' => JadwalPesanan::JENIS_INITIAL,
            'berlaku_sampai_at' => null,
        ]);
    }

    public function test_ambang_merah_berdefault_30_menit(): void
    {
        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => now()->addHours(2)->toIso8601String(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.red_threshold_minutes', DeadlineService::THRESHOLD_DEFAULT);
    }

    public function test_target_di_masa_lalu_ditolak(): void
    {
        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => now()->subHour()->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'DEADLINE_INVALID');

        $this->assertSame(0, $this->pesanan->fresh()->deadline_version);
    }

    public function test_ambang_merah_negatif_ditolak(): void
    {
        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => now()->addHours(2)->toIso8601String(),
                'red_threshold_minutes' => -5,
            ])
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'UNPROCESSABLE_CONTENT');
    }

    public function test_pesanan_belum_diterima_tidak_boleh_diberi_deadline(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_MENUNGGU]);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => now()->addHours(2)->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'DEADLINE_NOT_ALLOWED');
    }

    public function test_pesanan_terminal_ditolak_dengan_409(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_SELESAI]);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => now()->addHours(2)->toIso8601String(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('data.kode', 'PESANAN_TERMINAL');
    }

    /**
     * PRD § 7.3: pelanggan tidak boleh menetapkan deadline.
     */
    public function test_pelanggan_tidak_boleh_menetapkan_deadline(): void
    {
        $this->withHeaders($this->sebagai('pelanggan'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => now()->addHours(2)->toIso8601String(),
            ])
            ->assertStatus(403)
            ->assertJsonPath('data.kode', 'FORBIDDEN');
    }

    /**
     * Keputusan PO no.4: pemilik read-only, hanya admin yang boleh mengubah.
     */
    public function test_pemilik_tidak_boleh_mengubah_deadline(): void
    {
        $this->withHeaders($this->sebagai('pemilik'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => now()->addHours(2)->toIso8601String(),
            ])
            ->assertStatus(403)
            ->assertJsonPath('data.kode', 'FORBIDDEN');
    }

    public function test_pemilik_dapat_melihat_deadline(): void
    {
        $this->beriDeadline(180);

        $this->withHeaders($this->sebagai('pemilik'))
            ->getJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline")
            ->assertOk()
            ->assertJsonPath('data.id_pesanan', $this->pesanan->id_pesanan);
    }

    public function test_tanpa_token_ditolak_401(): void
    {
        $this->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", [
            'target_selesai_at' => now()->addHours(2)->toIso8601String(),
        ])
            ->assertStatus(401)
            ->assertJsonPath('data.kode', 'UNAUTHENTICATED');
    }

    /**
     * Idempotensi: key sama tidak membuat versi baru (PRD § 6.2).
     */
    public function test_idempotency_key_yang_sama_tidak_membuat_versi_baru(): void
    {
        $payload = [
            'target_selesai_at' => now()->addHours(3)->toIso8601String(),
            'red_threshold_minutes' => 30,
            'idempotency_key' => 'kunci-uji-1',
        ];

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", $payload)
            ->assertCreated()
            ->assertJsonPath('data.deadline_version', 1);

        // Kirim ulang dengan key sama tetapi isi berbeda → hasil lama.
        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => now()->addHours(9)->toIso8601String(),
                'red_threshold_minutes' => 99,
                'idempotency_key' => 'kunci-uji-1',
            ])
            ->assertCreated()
            ->assertJsonPath('data.deadline_version', 1)
            ->assertJsonPath('data.red_threshold_minutes', 30);

        $this->assertSame(1, JadwalPesanan::where('id_pesanan', $this->pesanan->id_pesanan)->count());
    }

    /**
     * PRD § 2.5: estimasi layanan hanya SARAN, bukan deadline otomatis.
     */
    public function test_saran_target_dihitung_dari_total_estimasi_layanan(): void
    {
        $saran = app(DeadlineService::class)->saranTargetSelesai($this->pesanan);

        // 45 + 60 menit = 105 menit dari sekarang.
        $this->assertNotNull($saran);
        $this->assertEqualsWithDelta(105, now()->diffInMinutes($saran), 1);
    }

    /**
     * Keputusan PO no.17: walk-in (tanpa slot) tetap boleh punya deadline.
     */
    public function test_walk_in_tanpa_slot_tetap_boleh_diberi_deadline(): void
    {
        $this->pesanan->update(['id_slot' => null]);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => now()->addHours(2)->toIso8601String(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.deadline_version', 1);
    }

    /**
     * Penetapan ulang pada pesanan yang sudah punya deadline bukan `initial`.
     */
    public function test_penetapan_ulang_dicatat_sebagai_koreksi_manual(): void
    {
        $this->beriDeadline(120);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => now()->addHours(5)->toIso8601String(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.deadline_version', 2);

        $this->assertDatabaseHas('tb_jadwal_pesanan', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'versi' => 2,
            'jenis_perubahan' => JadwalPesanan::JENIS_MANUAL,
        ]);
    }

    public function test_target_harus_setelah_waktu_mulai_pengerjaan(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan(now()->addHours(2));

        // Target sebelum waktu mulai aktual → ditolak.
        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => now()->addHour()->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'DEADLINE_INVALID');
    }
}
