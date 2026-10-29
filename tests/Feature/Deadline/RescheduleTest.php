<?php

namespace Tests\Feature\Deadline;

use App\Models\JadwalPesanan;
use App\Models\Pesanan;
use App\Models\SlotJadwal;

/**
 * Reschedule deadline (PRD fitur deadline § 4.4, § 6.2, § 7.4).
 *
 * Invarian yang dijaga: versi lama tetap ada, versi monoton, alasan wajib,
 * versi basi ditolak, dan kuota slot TIDAK tersentuh.
 */
class RescheduleTest extends DeadlineTestCase
{
    public function test_admin_dapat_menjadwalkan_ulang_deadline(): void
    {
        $this->beriDeadline(120, 30);

        $response = $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(6)->toIso8601String(),
                'red_threshold_minutes' => 45,
                'alasan' => 'Menunggu sparepart yang kompatibel.',
                'expected_deadline_version' => 1,
            ]);

        $response->assertOk()
            ->assertJsonPath('message', 'Deadline servis dijadwalkan ulang')
            ->assertJsonPath('data.deadline_version', 2)
            ->assertJsonPath('data.red_threshold_minutes', 45);

        $this->assertSame(2, $this->pesanan->fresh()->deadline_version);
    }

    /**
     * PRD § 5.2: versi lama tidak dihapus, hanya ditutup.
     */
    public function test_deadline_lama_tetap_tersimpan_di_riwayat(): void
    {
        $jadwalLama = $this->beriDeadline(120, 30);
        $targetLama = $jadwalLama->target_selesai_at->copy();

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(6)->toIso8601String(),
                'alasan' => 'Pengerjaan mundur karena antrean.',
                'expected_deadline_version' => 1,
            ])
            ->assertOk();

        // Versi 1 tetap ada, sudah ditutup, dan targetnya tidak berubah.
        $jadwalLama->refresh();
        $this->assertNotNull($jadwalLama->berlaku_sampai_at);
        $this->assertTrue($jadwalLama->target_selesai_at->equalTo($targetLama));

        // Tepat satu versi aktif, yaitu versi 2.
        $aktif = JadwalPesanan::where('id_pesanan', $this->pesanan->id_pesanan)
            ->aktif()->get();
        $this->assertCount(1, $aktif);
        $this->assertSame(2, $aktif->first()->versi);
    }

    public function test_reschedule_menyimpan_alasan_dan_pelaku(): void
    {
        $this->beriDeadline(120, 30);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(6)->toIso8601String(),
                'alasan' => 'Mekanik menangani pekerjaan darurat.',
                'expected_deadline_version' => 1,
            ])
            ->assertOk();

        $this->assertDatabaseHas('tb_jadwal_pesanan', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'versi' => 2,
            'jenis_perubahan' => JadwalPesanan::JENIS_RESCHEDULE,
            'alasan' => 'Mekanik menangani pekerjaan darurat.',
            'dibuat_oleh' => $this->admin->id_user,
        ]);
    }

    public function test_alasan_wajib_diisi(): void
    {
        $this->beriDeadline(120, 30);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(6)->toIso8601String(),
                'expected_deadline_version' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'UNPROCESSABLE_CONTENT');
    }

    public function test_alasan_terlalu_pendek_ditolak(): void
    {
        $this->beriDeadline(120, 30);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(6)->toIso8601String(),
                'alasan' => 'mepet',
                'expected_deadline_version' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'UNPROCESSABLE_CONTENT');
    }

    /**
     * Keputusan PO no.6: target baru wajib lebih besar dari deadline lama.
     */
    public function test_target_lebih_kecil_dari_deadline_lama_ditolak(): void
    {
        $this->beriDeadline(180, 30);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(2)->toIso8601String(),
                'alasan' => 'Mencoba memajukan target.',
                'expected_deadline_version' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'DEADLINE_INVALID');

        $this->assertSame(1, $this->pesanan->fresh()->deadline_version);
    }

    public function test_target_lebih_dari_30_hari_ke_depan_ditolak(): void
    {
        $this->beriDeadline(120, 30);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addDays(31)->toIso8601String(),
                'alasan' => 'Menunggu sparepart impor yang lama.',
                'expected_deadline_version' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'DEADLINE_INVALID');

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addDays(29)->toIso8601String(),
                'alasan' => 'Menunggu sparepart impor yang lama.',
                'expected_deadline_version' => 1,
            ])
            ->assertOk();
    }

    /**
     * PRD § 6.2: versi basi tidak boleh menimpa perubahan yang lebih baru.
     */
    public function test_versi_basi_menghasilkan_konflik(): void
    {
        $this->beriDeadline(120, 30);

        // Reschedule pertama → versi 2.
        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(5)->toIso8601String(),
                'alasan' => 'Reschedule pertama.',
                'expected_deadline_version' => 1,
            ])
            ->assertOk();

        // Request kedua masih mengira versi 1.
        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(8)->toIso8601String(),
                'alasan' => 'Reschedule dengan versi basi.',
                'expected_deadline_version' => 1,
            ])
            ->assertStatus(409)
            ->assertJsonPath('data.kode', 'DEADLINE_CONFLICT')
            ->assertJsonPath('data.versi_terkini', 2);

        // Tidak ada versi 3 yang tercipta.
        $this->assertSame(2, $this->pesanan->fresh()->deadline_version);
    }

    /**
     * PRD § 6.4: reschedule TIDAK boleh menyentuh kuota slot.
     */
    public function test_reschedule_tidak_mengubah_kuota_slot(): void
    {
        $this->beriDeadline(120, 30);

        $slotSebelum = SlotJadwal::find($this->pesanan->id_slot);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(6)->toIso8601String(),
                'alasan' => 'Pengerjaan mundur.',
                'expected_deadline_version' => 1,
            ])
            ->assertOk();

        $slotSesudah = SlotJadwal::find($this->pesanan->id_slot);

        $this->assertSame($slotSebelum->terisi, $slotSesudah->terisi);
        $this->assertSame($slotSebelum->kapasitas, $slotSesudah->kapasitas);
        // id_slot pada pesanan juga tidak berpindah.
        $this->assertSame($slotSebelum->id_slot, $this->pesanan->fresh()->id_slot);
    }

    public function test_pesanan_terminal_menolak_reschedule(): void
    {
        $this->beriDeadline(120, 30);
        $this->pesanan->update(['status' => Pesanan::STATUS_DIBATALKAN]);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(6)->toIso8601String(),
                'alasan' => 'Percobaan pada pesanan yang sudah dibatalkan.',
                'expected_deadline_version' => 1,
            ])
            ->assertStatus(409)
            ->assertJsonPath('data.kode', 'PESANAN_TERMINAL');
    }

    public function test_pelanggan_tidak_boleh_reschedule(): void
    {
        $this->beriDeadline(120, 30);

        $this->withHeaders($this->sebagai('pelanggan'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(6)->toIso8601String(),
                'alasan' => 'Pelanggan mencoba mengubah sendiri.',
                'expected_deadline_version' => 1,
            ])
            ->assertStatus(403)
            ->assertJsonPath('data.kode', 'FORBIDDEN');
    }

    /**
     * PRD § 6.2: retry dengan key sama tidak menggandakan versi.
     */
    public function test_idempotency_key_mencegah_versi_ganda(): void
    {
        $this->beriDeadline(120, 30);

        $payload = [
            'target_selesai_at' => now()->addHours(6)->toIso8601String(),
            'alasan' => 'Pengerjaan mundur karena antrean padat.',
            'expected_deadline_version' => 1,
            'idempotency_key' => 'resched-uji-1',
        ];

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", $payload)
            ->assertOk()
            ->assertJsonPath('data.deadline_version', 2);

        // Kirim ulang dengan key sama → tetap versi 2.
        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", $payload)
            ->assertOk()
            ->assertJsonPath('data.deadline_version', 2);

        $this->assertSame(2, JadwalPesanan::where('id_pesanan', $this->pesanan->id_pesanan)->count());
    }

    public function test_riwayat_versi_dapat_dibaca_admin(): void
    {
        $this->beriDeadline(120, 30);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(6)->toIso8601String(),
                'alasan' => 'Pengerjaan mundur karena antrean padat.',
                'expected_deadline_version' => 1,
            ])
            ->assertOk();

        $this->withHeaders($this->sebagai('admin'))
            ->getJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/deadline")
            ->assertOk()
            ->assertJsonCount(2, 'data.riwayat')
            ->assertJsonPath('data.riwayat.0.versi', 1)
            ->assertJsonPath('data.riwayat.0.aktif', false)
            ->assertJsonPath('data.riwayat.1.versi', 2)
            ->assertJsonPath('data.riwayat.1.aktif', true)
            ->assertJsonPath('data.riwayat.1.alasan', 'Pengerjaan mundur karena antrean padat.');
    }

    public function test_reschedule_tercatat_pada_riwayat_status(): void
    {
        $this->beriDeadline(120, 30);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(6)->toIso8601String(),
                'alasan' => 'Pengerjaan mundur karena antrean padat.',
                'expected_deadline_version' => 1,
            ])
            ->assertOk();

        $this->assertDatabaseHas('tb_riwayat_status', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'jenis_peristiwa' => 'deadline_rescheduled',
        ]);
    }

    public function test_reschedule_mengirim_notifikasi_ke_pelanggan(): void
    {
        $this->beriDeadline(120, 30);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(6)->toIso8601String(),
                'alasan' => 'Pengerjaan mundur karena antrean padat.',
                'expected_deadline_version' => 1,
            ])
            ->assertOk();

        $this->assertDatabaseHas('tb_notifikasi', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'jenis' => 'deadline_rescheduled',
        ]);
    }
}
