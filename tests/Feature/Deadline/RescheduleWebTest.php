<?php

namespace Tests\Feature\Deadline;

use App\Models\JadwalPesanan;
use App\Models\Pesanan;
use App\Services\DeadlineService;

/**
 * UI reschedule di panel admin web (PRD fitur deadline § 7.4).
 *
 * Endpoint web memakai DeadlineService yang sama dengan API mobile,
 * sehingga aturan bisnis (versi, memundurkan, alasan) tidak bisa menyimpang.
 */
class RescheduleWebTest extends DeadlineTestCase
{
    public function test_admin_dapat_reschedule_dari_panel_web(): void
    {
        $this->beriDeadline(120, 30);

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => $this->targetWeb(6),
                'red_threshold_minutes' => 20,
                'alasan' => 'Menunggu sparepart rem yang kompatibel.',
                'expected_deadline_version' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $segar = $this->pesanan->fresh();

        $this->assertSame(2, $segar->deadline_version);
        $this->assertSame(20, $segar->red_threshold_minutes);
        $this->assertTrue($segar->target_selesai_at->isAfter(now()->addHours(5)));

        // Versi lama ditutup, bukan dihapus (audit PRD § 5.2).
        $this->assertNotNull(
            JadwalPesanan::where('id_pesanan', $segar->id_pesanan)->where('versi', 1)->first()->berlaku_sampai_at,
        );
    }

    public function test_reschedule_web_mengirim_notifikasi_ke_pelanggan(): void
    {
        $this->beriDeadline(120, 30);

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => $this->targetWeb(6),
                'alasan' => 'Antrean mekanik padat.',
                'expected_deadline_version' => 1,
            ])
            ->assertOk();

        $this->assertDatabaseHas('tb_notifikasi', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'jenis' => 'deadline_rescheduled',
        ]);
    }

    public function test_versi_tidak_cocok_ditolak(): void
    {
        $this->beriDeadline(120, 30);

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => $this->targetWeb(6),
                'alasan' => 'Versi sengaja salah.',
                'expected_deadline_version' => 99,
            ])
            ->assertStatus(409)
            ->assertJsonPath('data.kode', 'DEADLINE_CONFLICT');
    }

    public function test_target_baru_harus_memundurkan(): void
    {
        $this->beriDeadline(240, 30); // target 4 jam lagi

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => $this->targetWeb(1), // cuma 1 jam — dimajukan
                'alasan' => 'Dicoba dimajukan.',
                'expected_deadline_version' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'DEADLINE_INVALID');
    }

    public function test_alasan_wajib_diisi(): void
    {
        $this->beriDeadline(120, 30);

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => $this->targetWeb(6),
                'alasan' => '',
                'expected_deadline_version' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['alasan']);
    }

    /**
     * Reschedule pesanan yang belum pernah punya deadline ditolak dengan
     * konflik versi — konsisten dengan endpoint API mobile (PRD § 7.4):
     * reschedule mensyaratkan versi yang cocok, dan versi 0 berarti belum
     * ada deadline untuk dijadwalkan ulang.
     */
    public function test_pesanan_tanpa_deadline_ditolak(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => $this->targetWeb(6),
                'alasan' => 'Belum ada deadline.',
                'expected_deadline_version' => 1,
            ])
            ->assertStatus(409);

        $this->assertSame(0, $this->pesanan->fresh()->deadline_version);
    }

    public function test_halaman_detail_memuat_tombol_dan_modal_reschedule(): void
    {
        $this->beriDeadline(120, 30);
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);

        $this->actingAs($this->admin)
            ->get("/admin/pesanan/{$this->pesanan->id_pesanan}")
            ->assertOk()
            ->assertSee('Jadwalkan Ulang')
            ->assertSee('id="modal-reschedule"', false)
            // Versi saat ini disematkan ke form sebagai pengaman konflik.
            ->assertSee('name="expected_deadline_version"', false);
    }

    public function test_tombol_reschedule_tidak_tampil_saat_terminal(): void
    {
        $this->beriDeadline(120, 30);
        $this->pesanan->update(['status' => Pesanan::STATUS_SELESAI]);

        $this->actingAs($this->admin)
            ->get("/admin/pesanan/{$this->pesanan->id_pesanan}")
            ->assertOk()
            ->assertDontSee('Jadwalkan Ulang');
    }

    public function test_tamu_tidak_bisa_reschedule(): void
    {
        $this->beriDeadline(120, 30);

        $this->post("/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [])
            ->assertRedirect('/login');
    }
}
