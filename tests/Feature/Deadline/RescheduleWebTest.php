<?php

namespace Tests\Feature\Deadline;

use App\Models\JadwalPesanan;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\User;
use App\Services\DeadlineService;
use Illuminate\Testing\TestResponse;

/**
 * UI reschedule di panel admin web (PRD fitur deadline § 7.4).
 *
 * Aturan bisnis (versi, memundurkan, alasan, batas 30 hari) dijaga
 * DeadlineService; panel web satu-satunya jalur untuk menjadwalkan ulang.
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
     * konflik versi: versi 0 berarti belum ada deadline untuk dijadwalkan ulang.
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

    /** Jejak audit: alasan dan pelaku tersimpan, juga tercatat di riwayat status. */
    public function test_alasan_dan_pelaku_tersimpan_di_riwayat(): void
    {
        $this->beriDeadline(120, 30);

        $this->kirim(['alasan' => 'Mekanik menangani pekerjaan darurat.'])->assertOk();

        $this->assertDatabaseHas('tb_jadwal_pesanan', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'versi' => 2,
            'jenis_perubahan' => JadwalPesanan::JENIS_RESCHEDULE,
            'alasan' => 'Mekanik menangani pekerjaan darurat.',
            'dibuat_oleh' => $this->admin->id_user,
        ]);
        $this->assertDatabaseHas('tb_riwayat_status', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'jenis_peristiwa' => 'deadline_rescheduled',
        ]);
    }

    public function test_alasan_terlalu_pendek_ditolak(): void
    {
        $this->beriDeadline(120, 30);

        $this->kirim(['alasan' => 'mepet'])->assertStatus(422)->assertJsonValidationErrors(['alasan']);
    }

    public function test_target_lebih_dari_30_hari_ke_depan_ditolak(): void
    {
        $this->beriDeadline(120, 30);

        $this->kirim(['target_selesai_at' => $this->targetWeb(31 * 24)])
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'DEADLINE_INVALID');

        $this->kirim(['target_selesai_at' => $this->targetWeb(29 * 24)])->assertOk();
    }

    public function test_reschedule_tidak_mengubah_kuota_slot(): void
    {
        $this->beriDeadline(120, 30);
        $slotSebelum = SlotJadwal::find($this->pesanan->id_slot);

        $this->kirim()->assertOk();

        $this->assertSame($slotSebelum->terisi, $slotSebelum->fresh()->terisi);
        $this->assertSame($slotSebelum->id_slot, $this->pesanan->fresh()->id_slot);
    }

    public function test_pesanan_terminal_menolak_reschedule(): void
    {
        $this->beriDeadline(120, 30);
        $this->pesanan->update(['status' => Pesanan::STATUS_DIBATALKAN]);

        $this->kirim()->assertStatus(409)->assertJsonPath('data.kode', 'PESANAN_TERMINAL');
    }

    public function test_pemilik_tidak_bisa_reschedule(): void
    {
        $this->beriDeadline(120, 30);

        $this->kirim([], $this->pemilik)->assertForbidden();
        $this->assertSame(1, $this->pesanan->fresh()->deadline_version);
    }

    /** @param  array<string, mixed>  $ganti */
    private function kirim(array $ganti = [], ?User $sebagai = null): TestResponse
    {
        return $this->actingAs($sebagai ?? $this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", array_merge([
                'target_selesai_at' => $this->targetWeb(6),
                'alasan' => 'Pengerjaan mundur karena antrean padat.',
                'expected_deadline_version' => 1,
            ], $ganti));
    }
}
