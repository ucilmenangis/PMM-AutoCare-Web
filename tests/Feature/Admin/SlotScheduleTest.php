<?php

namespace Tests\Feature\Admin;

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

    public function test_same_business_date_past_start_is_rejected_even_when_utc_date_differs(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-21 18:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.slot.store'), [
                'tanggal' => '2026-09-22',
                'jam_mulai' => '00:30',
                'jam_selesai' => '02:00',
                'kuota' => 2,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.jam_mulai.0', 'Waktu mulai slot harus lebih besar dari waktu bisnis sekarang.');
    }

    public function test_start_equal_to_wib_business_now_is_rejected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-21 18:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.slot.store'), [
                'tanggal' => '2026-09-22',
                'jam_mulai' => '01:00',
                'jam_selesai' => '02:00',
                'kuota' => 2,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.jam_mulai.0', 'Waktu mulai slot harus lebih besar dari waktu bisnis sekarang.');
    }

    public function test_calendar_date_before_wib_today_is_rejected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-21 18:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.slot.store'), [
                'tanggal' => '2026-09-21',
                'jam_mulai' => '10:00',
                'jam_selesai' => '11:00',
                'kuota' => 2,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.tanggal.0', 'Tanggal slot tidak boleh di masa lampau. Pilih hari ini atau setelahnya.');
    }

    public function test_same_day_past_hour_is_rejected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-22 06:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.slot.store'), [
                'tanggal' => '2026-09-22',
                'jam_mulai' => '12:00',
                'jam_selesai' => '13:00',
                'kuota' => 2,
            ])
            ->assertStatus(422);
    }

    public function test_edit_validates_new_start_against_business_now(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-21 18:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();
        $slot = SlotJadwal::create([
            'tanggal' => '2026-09-22',
            'jam_mulai' => '10:00',
            'jam_selesai' => '11:00',
            'kapasitas' => 2,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);
        $this->actingAs($admin)
            ->putJson(route('admin.slot.update', $slot), [
                'jam_mulai' => '00:30',
                'jam_selesai' => '02:00',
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
            'kapasitas' => 2,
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

    public function test_owner_can_read_slots_but_cannot_write_them(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-21 00:00:00', 'UTC'));
        $owner = User::factory()->pemilik()->create();

        $this->actingAs($owner)
            ->get(route('admin.slot.index'))
            ->assertOk();

        $this->actingAs($owner)
            ->postJson(route('admin.slot.store'), [
                'tanggal' => '2026-09-22',
                'jam_mulai' => '10:00',
                'jam_selesai' => '11:00',
                'kuota' => 2,
            ])
            ->assertForbidden();
    }

    public function test_admin_can_create_future_slot(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-21 00:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.slot.store'), [
                'tanggal' => '2026-09-22',
                'jam_mulai' => '10:00',
                'jam_selesai' => '11:00',
                'kuota' => 2,
            ])
            ->assertOk();

        $this->assertDatabaseHas('tb_slot_jadwal', [
            'tanggal' => '2026-09-22 00:00:00',
            'jam_mulai' => '10:00',
        ]);
    }
}
