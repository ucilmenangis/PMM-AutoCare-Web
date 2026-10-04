<?php

namespace Tests\Feature\Admin;

use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SlotScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Slot mentah buatan command slot:buat-otomatis.
     */
    private function slot(string $tanggal, string $mulai = '10:00', string $selesai = '11:00', array $ganti = []): SlotJadwal
    {
        return SlotJadwal::create(array_merge([
            'tanggal' => $tanggal,
            'jam_mulai' => $mulai,
            'jam_selesai' => $selesai,
            'kapasitas' => 1,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ], $ganti));
    }

    public function test_slot_outside_operating_hours_is_rejected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-21 18:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();
        $slot = $this->slot('2026-09-22');

        $pesan = $this->actingAs($admin)
            ->putJson(route('admin.slot.update', $slot), [
                'jam_mulai' => '00:30',
                'jam_selesai' => '02:00',
                'kuota' => 1,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertStatus(422)
            ->json('errors.jam_mulai.0');

        $this->assertStringStartsWith('Jam operasional bengkel', $pesan);
    }

    public function test_start_equal_to_wib_business_now_is_rejected(): void
    {
        // 03:00 UTC = 10:00 WIB.
        Carbon::setTestNow(Carbon::parse('2026-09-22 03:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();
        $slot = $this->slot('2026-09-22', '12:00', '13:00');

        $this->actingAs($admin)
            ->putJson(route('admin.slot.update', $slot), [
                'jam_mulai' => '10:00',
                'jam_selesai' => '11:00',
                'kuota' => 1,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.jam_mulai.0', 'Waktu mulai slot harus lebih besar dari waktu bisnis sekarang.');
    }

    public function test_slot_hari_lampau_tidak_dapat_diubah(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-22 03:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();
        $slot = $this->slot('2026-09-21');

        $this->actingAs($admin)
            ->putJson(route('admin.slot.update', $slot), [
                'jam_mulai' => '10:00',
                'jam_selesai' => '11:00',
                'kuota' => 1,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.jam_mulai.0', fn ($p) => str_contains($p, 'sudah lewat'));
    }

    public function test_same_day_past_hour_is_rejected(): void
    {
        // 06:00 UTC = 13:00 WIB. Slot 15:00 masih di depan, tapi digeser
        // ke 12:00 yang sudah lewat → harus ditolak.
        Carbon::setTestNow(Carbon::parse('2026-09-22 06:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();
        $slot = $this->slot('2026-09-22', '15:00', '16:00');

        $this->actingAs($admin)
            ->putJson(route('admin.slot.update', $slot), [
                'jam_mulai' => '12:00',
                'jam_selesai' => '13:00',
                'kuota' => 1,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.jam_mulai.0', 'Waktu mulai slot harus lebih besar dari waktu bisnis sekarang.');
    }

    public function test_edit_validates_new_start_against_business_now(): void
    {
        // 03:00 UTC = 10:00 WIB; slot 12:00 belum lewat, jam baru 09:00 sudah lewat.
        Carbon::setTestNow(Carbon::parse('2026-09-22 03:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();
        $slot = SlotJadwal::create([
            'tanggal' => '2026-09-22',
            'jam_mulai' => '12:00',
            'jam_selesai' => '13:00',
            'kapasitas' => 1,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);
        $this->actingAs($admin)
            ->putJson(route('admin.slot.update', $slot), [
                'jam_mulai' => '09:00',
                'jam_selesai' => '10:00',
                'kuota' => $slot->kapasitas,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.jam_mulai.0', 'Waktu mulai slot harus lebih besar dari waktu bisnis sekarang.');
    }

    public function test_past_slot_cannot_be_moved_to_future_start(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-22 06:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();
        $slot = SlotJadwal::create([
            'tanggal' => '2026-09-22',
            'jam_mulai' => '10:00',
            'jam_selesai' => '11:00',
            'kapasitas' => 1,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->actingAs($admin)
            ->putJson(route('admin.slot.update', $slot), [
                'jam_mulai' => '15:00',
                'jam_selesai' => '16:00',
                'kuota' => $slot->kapasitas,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.jam_mulai.0',
                'Slot ini sudah lewat (22/09/2026 10:00) dan jadwalnya tidak dapat diubah lagi.',
            );
    }

    public function test_jam_slot_yang_sudah_dipesan_tidak_dapat_diubah(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-21 03:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();
        $slot = SlotJadwal::create([
            'tanggal' => '2026-09-22',
            'jam_mulai' => '10:30',
            'jam_selesai' => '12:30',
            'kapasitas' => 1,
            'terisi' => 1,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);
        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = $pelanggan->mobil()->create([
            'plat_nomor' => 'N 3030 SL', 'merk' => 'Toyota', 'tipe' => 'Avanza', 'tahun' => 2018,
        ]);
        Pesanan::create([
            'kode_pesanan' => 'PMM-20260922-001',
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'id_slot' => $slot->id_slot,
            'keluhan' => 'Rem berdecit',
            'status' => Pesanan::STATUS_MENUNGGU,
            'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0,
            'waktu_pesan' => now(),
        ]);

        $this->actingAs($admin)
            ->putJson(route('admin.slot.update', $slot), [
                'jam_mulai' => '13:30',
                'jam_selesai' => '15:30',
                'kuota' => 1,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['jam_mulai']);

        $this->assertStringStartsWith('10:30', (string) $slot->fresh()->jam_mulai);

        // Jam tetap, status diubah: tetap boleh.
        $this->actingAs($admin)
            ->putJson(route('admin.slot.update', $slot), [
                'jam_mulai' => '10:30',
                'jam_selesai' => '12:30',
                'kuota' => 1,
                'status' => SlotJadwal::STATUS_DITUTUP,
            ])
            ->assertOk();

        $this->assertSame(SlotJadwal::STATUS_DITUTUP, $slot->fresh()->status);
    }

    public function test_owner_can_read_slots_but_cannot_write_them(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-21 00:00:00', 'UTC'));
        $owner = User::factory()->pemilik()->create();
        $slot = $this->slot('2026-09-22');

        $this->actingAs($owner)
            ->get(route('admin.slot.index'))
            ->assertOk();

        $this->actingAs($owner)
            ->putJson(route('admin.slot.update', $slot), [
                'jam_mulai' => '10:00',
                'jam_selesai' => '11:00',
                'kuota' => 1,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertForbidden();
    }

    public function test_admin_can_edit_future_slot_but_can_no_longer_delete_it(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-21 00:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();
        $slot = $this->slot('2026-09-22');

        // Edit masih boleh.
        $this->actingAs($admin)
            ->putJson(route('admin.slot.update', $slot), [
                'jam_mulai' => '10:00',
                'jam_selesai' => '11:00',
                'kuota' => 1,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertOk();

        // Hapus manual tidak tersedia — route DELETE-nya tidak ada lagi,
        // jadi Laravel menolak metodenya (405) pada path yang sama.
        $this->actingAs($admin)
            ->deleteJson("/admin/slot/{$slot->id_slot}")
            ->assertStatus(405);

        $this->assertNotNull($slot->fresh());
    }
}
