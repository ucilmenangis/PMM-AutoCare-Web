<?php

namespace Tests\Feature\Admin;

use App\Models\Mekanik;
use App\Models\SlotJadwal;
use App\Models\User;
use App\Support\WaktuBisnis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Perbaikan temuan Business Analyst #6 dan #9.
 *
 * - #6: kuota slot diikat ke jumlah mekanik aktif, bukan angka tetap 20.
 * - #9: jam slot dibatasi jam operasional (lihat config app.jam_buka/jam_tutup)
 *       tidak boleh saling tumpang tindih.
 */
class SlotKapasitasJamTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());

        // Dua mekanik aktif → kuota maksimal 2.
        Mekanik::create(['nama' => 'Andi Wijaya', 'spesialis' => 'mesin', 'aktif' => true]);
        Mekanik::create(['nama' => 'Joko Susilo', 'spesialis' => 'kaki-kaki', 'aktif' => true]);
    }

    private function besok(): string
    {
        return WaktuBisnis::hariIni()->addDay()->toDateString();
    }

    /**
     * Slot buatan command slot:buat-otomatis yang akan diuji lewat update.
     */
    private function slotBesok(string $mulai = '08:30', string $selesai = '10:30'): SlotJadwal
    {
        return SlotJadwal::create([
            'tanggal' => $this->besok(),
            'jam_mulai' => $mulai,
            'jam_selesai' => $selesai,
            'kapasitas' => 2,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);
    }

    /**
     * Ubah jam slot via endpoint edit yang dipertahankan.
     */
    private function putJam(SlotJadwal $slot, string $mulai, string $selesai): TestResponse
    {
        return $this->putJson("/admin/slot/{$slot->id_slot}", [
            'jam_mulai' => $mulai,
            'jam_selesai' => $selesai,
            'kuota' => 2,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);
    }

    /**
     * Ubah kuota slot via endpoint edit yang dipertahankan.
     */
    private function putKuota(SlotJadwal $slot, int $kuota): TestResponse
    {
        return $this->putJson("/admin/slot/{$slot->id_slot}", [
            'jam_mulai' => substr($slot->jam_mulai, 0, 5),
            'jam_selesai' => substr($slot->jam_selesai, 0, 5),
            'kuota' => $kuota,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);
    }

    // ==================================================================
    // #6 — kuota diikat ke jumlah mekanik aktif
    // ==================================================================

    public function test_kuota_melampaui_jumlah_mekanik_ditolak(): void
    {
        $this->putKuota($this->slotBesok(), 3) // aktif cuma 2
            ->assertStatus(422)
            ->assertJsonPath('errors.kuota.0', fn ($p) => str_contains($p, 'mekanik aktif'));
    }

    public function test_kuota_sama_dengan_jumlah_mekanik_diterima(): void
    {
        $this->putKuota($this->slotBesok(), 2)->assertOk();
    }

    public function test_kuota_ikut_naik_saat_mekanik_ditambah(): void
    {
        $slot = $this->slotBesok();

        // Awalnya maksimal 2.
        $this->putKuota($slot, 3)->assertStatus(422);

        Mekanik::create(['nama' => 'Hendra Gunawan', 'spesialis' => 'mesin', 'aktif' => true]);

        // Sekarang maksimal 3 — kuota 3 diterima.
        $this->putKuota($slot, 3)->assertOk();
    }

    public function test_mekanik_nonaktif_tidak_menambah_kuota(): void
    {
        Mekanik::create(['nama' => 'Bayu Setiawan', 'spesialis' => 'mesin', 'aktif' => false]);

        // Masih 2 mekanik AKTIF → kuota 3 tetap ditolak.
        $this->putKuota($this->slotBesok(), 3)->assertStatus(422);
    }

    // ==================================================================
    // #9 — jam operasional (dari config)
    // ==================================================================

    public function test_jam_di_luar_operasional_ditolak(): void
    {
        $slot = $this->slotBesok();
        $this->putJson("/admin/slot/{$slot->id_slot}", [
            'jam_mulai' => '02:00',
            'jam_selesai' => '04:00',
            'kuota' => 2,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.jam_mulai.0', fn ($p) => str_contains($p, 'operasional'));
    }

    public function test_jam_selesai_melewati_jam_tutup_ditolak(): void
    {
        $slot = $this->slotBesok();
        $this->putJson("/admin/slot/{$slot->id_slot}", [
            'jam_mulai' => '20:00',
            'jam_selesai' => '23:00',
            'kuota' => 2,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ])->assertStatus(422);
    }

    public function test_jam_tepat_di_batas_operasional_diterima(): void
    {
        $slot = $this->slotBesok();
        $this->putJson("/admin/slot/{$slot->id_slot}", [
            'jam_mulai' => '08:30',
            'jam_selesai' => '17:30',
            'kuota' => 2,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ])->assertOk();
    }

    // ==================================================================
    // #9 — tumpang tindih rentang waktu
    // ==================================================================

    /**
     * Inti temuan #9: pengecekan lama hanya membandingkan `jam_mulai`
     * persis, sehingga 08:00–10:00 dan 09:00–11:00 sama-sama lolos
     * padahal rentang 09:00–10:00 bentrok.
     */
    public function test_slot_tumpang_tindih_ditolak(): void
    {
        // Slot tetap 08:30–10:30; slot lain digeser menimpanya.
        $this->slotBesok();
        $slot = $this->slotBesok('14:00', '16:00');

        $this->putJam($slot, '09:30', '11:30')
            ->assertStatus(422)
            ->assertJsonPath('errors.jam_mulai.0', fn ($p) => str_contains($p, 'tumpang tindih'));
    }

    public function test_slot_di_dalam_rentang_yang_sudah_ada_ditolak(): void
    {
        $this->slotBesok();
        $slot = $this->slotBesok('14:00', '16:00');

        // 09:30–10:30 seluruhnya berada di dalam 08:30–10:30.
        $this->putJam($slot, '09:30', '10:30')->assertStatus(422);
    }

    /**
     * Bersinggungan di ujung BUKAN tumpang tindih: 08:30–10:30 lalu
     * 10:30–12:30 harus tetap boleh.
     */
    public function test_slot_bersinggungan_ujung_diterima(): void
    {
        $this->slotBesok();
        $slot = $this->slotBesok('14:00', '16:00');

        $this->putJam($slot, '10:30', '12:30')->assertOk();

        $this->assertSame(2, SlotJadwal::whereDate('tanggal', $this->besok())->count());
    }

    public function test_slot_tanggal_berbeda_tidak_dianggap_tumpang_tindih(): void
    {
        $besok = $this->slotBesok();
        $lusa = SlotJadwal::create([
            'tanggal' => WaktuBisnis::hariIni()->addDays(2)->toDateString(),
            'jam_mulai' => '08:30',
            'jam_selesai' => '10:30',
            'kapasitas' => 2,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->putKuota($lusa, 2)->assertOk();
    }

    // ==================================================================
    // Update slot — aturan yang sama
    // ==================================================================

    public function test_edit_slot_kuota_melampaui_mekanik_ditolak(): void
    {
        $slot = SlotJadwal::create([
            'tanggal' => $this->besok(),
            'jam_mulai' => '08:30',
            'jam_selesai' => '10:30',
            'kapasitas' => 2,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->putJson("/admin/slot/{$slot->id_slot}", [
            'jam_mulai' => '08:30',
            'jam_selesai' => '10:30',
            'kuota' => 9,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.kuota.0', fn ($p) => str_contains($p, 'mekanik aktif'));
    }

    public function test_edit_slot_ke_jam_di_luar_operasional_ditolak(): void
    {
        $slot = SlotJadwal::create([
            'tanggal' => $this->besok(),
            'jam_mulai' => '08:30',
            'jam_selesai' => '10:30',
            'kapasitas' => 2,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->putJson("/admin/slot/{$slot->id_slot}", [
            'jam_mulai' => '03:00',
            'jam_selesai' => '05:00',
            'kuota' => 2,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ])->assertStatus(422);
    }

    public function test_edit_slot_tumpang_tindih_dengan_slot_lain_ditolak(): void
    {
        SlotJadwal::create([
            'tanggal' => $this->besok(), 'jam_mulai' => '10:30',
            'jam_selesai' => '12:30', 'kapasitas' => 2, 'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $slot = SlotJadwal::create([
            'tanggal' => $this->besok(), 'jam_mulai' => '08:30',
            'jam_selesai' => '09:00', 'kapasitas' => 2, 'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        // Digeser jadi 09:30–11:00 → menimpa slot 10:00–12:00.
        $this->putJson("/admin/slot/{$slot->id_slot}", [
            'jam_mulai' => '09:30',
            'jam_selesai' => '11:30',
            'kuota' => 2,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ])->assertStatus(422);
    }
}
