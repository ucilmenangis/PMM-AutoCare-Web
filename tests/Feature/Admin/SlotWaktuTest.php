<?php

namespace Tests\Feature\Admin;

use App\Models\Mekanik;
use App\Models\SlotJadwal;
use App\Models\User;
use App\Support\WaktuBisnis;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Aturan waktu pada pengelolaan slot (PRD § 9).
 *
 * Slot TIDAK dibuat lewat HTTP (jadwal digenerate command `slot:buat-otomatis`),
 * jadi penjagaan waktu diuji lewat endpoint update: admin tidak boleh
 * memindahkan slot ke waktu yang sudah lewat. Sistem juga harus memakai
 * kalender bisnis (Asia/Jakarta), bukan UTC, agar penolakan tidak salah
 * sasaran pada pukul 00:00–07:00 WIB.
 */
class SlotWaktuTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();

        // Kuota maksimal diikat ke jumlah mekanik aktif (temuan BA #6),
        // jadi test ini butuh mekanik aktif agar kuota > 1 bisa diterima.
        Mekanik::create(['nama' => 'Andi Wijaya', 'spesialis' => 'mesin', 'aktif' => true]);
        Mekanik::create(['nama' => 'Joko Susilo', 'spesialis' => 'kaki-kaki', 'aktif' => true]);
        Mekanik::create(['nama' => 'Hendra Gunawan', 'spesialis' => 'kaki-kaki', 'aktif' => true]);
    }

    /**
     * Bikin slot mentah lewat model — cerminan apa yang dihasilkan
     * command slot:buat-otomatis.
     */
    private function slot(int $offsetHari, string $mulai = '09:00', string $selesai = '11:00', array $ganti = []): SlotJadwal
    {
        return SlotJadwal::create(array_merge([
            'tanggal' => WaktuBisnis::hariIni()->addDays($offsetHari)->toDateString(),
            'jam_mulai' => $mulai,
            'jam_selesai' => $selesai,
            'kapasitas' => 3,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ], $ganti));
    }

    // ==================================================================
    // Slot hari ini yang sudah lewat ditolak saat diubah
    // ==================================================================

    public function test_slot_hari_ini_yang_sudah_lewat_tidak_dapat_diubah_waktunya(): void
    {
        $this->travelTo(Carbon::parse(WaktuBisnis::tanggalHariIni().' 13:00:00', WaktuBisnis::timezone()));

        $slot = $this->slot(0, '09:00', '11:00');

        $this->actingAs($this->admin)
            ->putJson("/admin/slot/{$slot->id_slot}", [
                'jam_mulai' => '14:00',
                'jam_selesai' => '16:00',
                'kuota' => 3,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertStatus(422);
    }

    /**
     * Aturan jam operasional (temuan BA #9): jam di luar jam buka–tutup
     * ditolak, termasuk slot dini hari yang tidak masuk akal untuk bengkel.
     */
    public function test_jam_dini_hari_ditolak(): void
    {
        $slot = $this->slot(1);

        $this->actingAs($this->admin)
            ->putJson("/admin/slot/{$slot->id_slot}", [
                'jam_mulai' => '00:01',
                'jam_selesai' => '01:00',
                'kuota' => 2,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.jam_mulai.0', fn ($p) => str_contains($p, 'operasional'));
    }

    /**
     * Slot hari ini yang jamnya BELUM lewat tetap boleh dipindah, asalkan
     * masih dalam jam operasional.
     */
    public function test_slot_hari_ini_yang_belum_lewat_masih_dapat_diubah(): void
    {
        $this->travelTo(WaktuBisnis::parseWebDateTime(
            WaktuBisnis::tanggalHariIni().'T07:00'
        ));

        $slot = $this->slot(0, '08:30', '10:30');

        $this->actingAs($this->admin)
            ->putJson("/admin/slot/{$slot->id_slot}", [
                'jam_mulai' => '10:30',
                'jam_selesai' => '12:30',
                'kuota' => 2,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertOk();

        $this->assertSame('10:30', substr($slot->fresh()->jam_mulai, 0, 5));
    }

    // ==================================================================
    // update — penolakan mengubah slot yang sudah lewat
    // ==================================================================

    public function test_slot_yang_sudah_lewat_tidak_dapat_diubah(): void
    {
        $slot = $this->slot(-1);

        $this->actingAs($this->admin)
            ->putJson("/admin/slot/{$slot->id_slot}", [
                'jam_mulai' => '14:00',
                'jam_selesai' => '16:00',
                'kuota' => 3,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.jam_mulai.0', fn ($pesan) => str_contains($pesan, 'sudah lewat'));

        // Jadwal lama tidak boleh berubah. Bandingkan sebagai jam (bukan string
        // mentah) karena SQLite menyimpan '09:00' dan MySQL '09:00:00'.
        $this->assertSame('09:00', substr($slot->fresh()->jam_mulai, 0, 5));
    }

    public function test_slot_hari_ini_yang_jamnya_sudah_lewat_tidak_dapat_diubah(): void
    {
        // Slot pukul 00:01 hari ini — selalu sudah lewat saat test berjalan,
        // kecuali tepat pada detik pertama pergantian hari.
        $slot = SlotJadwal::create([
            'tanggal' => WaktuBisnis::hariIni()->toDateString(),
            'jam_mulai' => '00:01',
            'jam_selesai' => '01:00',
            'kapasitas' => 3,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->actingAs($this->admin)
            ->putJson("/admin/slot/{$slot->id_slot}", [
                'jam_mulai' => '14:00',
                'jam_selesai' => '16:00',
                'kuota' => 3,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertStatus(422);
    }

    public function test_slot_mendatang_masih_dapat_diubah(): void
    {
        $slot = SlotJadwal::create([
            'tanggal' => WaktuBisnis::hariIni()->addDay()->toDateString(),
            'jam_mulai' => '09:00',
            'jam_selesai' => '11:00',
            'kapasitas' => 3,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->actingAs($this->admin)
            ->putJson("/admin/slot/{$slot->id_slot}", [
                'jam_mulai' => '14:00',
                'jam_selesai' => '16:00',
                'kuota' => 3, // maksimal = jumlah mekanik aktif
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertOk();

        $this->assertSame('14:00', substr($slot->fresh()->jam_mulai, 0, 5));
        $this->assertSame(3, $slot->fresh()->kapasitas);
    }

    // ==================================================================
    // Aturan lain dari PRD § 9 no.3 — kuota tidak boleh di bawah terisi
    // ==================================================================

    public function test_kuota_tidak_boleh_kurang_dari_yang_sudah_terisi(): void
    {
        $slot = SlotJadwal::create([
            'tanggal' => WaktuBisnis::hariIni()->addDay()->toDateString(),
            'jam_mulai' => '09:00',
            'jam_selesai' => '11:00',
            'kapasitas' => 5,
            'terisi' => 4,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->actingAs($this->admin)
            ->putJson("/admin/slot/{$slot->id_slot}", [
                'jam_mulai' => '09:00',
                'jam_selesai' => '11:00',
                'kuota' => 2,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.kuota.0', fn ($pesan) => str_contains($pesan, 'sudah terisi'));
    }

    public function test_jam_selesai_harus_setelah_jam_mulai(): void
    {
        $slot = $this->slot(1);
        $this->actingAs($this->admin)
            ->putJson("/admin/slot/{$slot->id_slot}", [
                'jam_mulai' => '14:00',
                'jam_selesai' => '09:00',
                'kuota' => 3,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['jam_selesai']);
    }

    // ==================================================================
    // Timezone bisnis
    // ==================================================================

    /**
     * Pukul 02:00 WIB adalah 19:00 UTC hari SEBELUMNYA. Gate berbasis
     * `today()` (UTC) akan membuang slot hari ini — test ini mengunci
     * perbaikan tersebut.
     */
    public function test_gate_memakai_kalender_jakarta_bukan_utc(): void
    {
        $jakarta = WaktuBisnis::timezone();
        $this->assertSame('Asia/Jakarta', $jakarta);

        // Titik waktu yang bermasalah: 02:00 WIB.
        $this->travelTo(Carbon::parse('2026-09-27 02:00:00', $jakarta));

        $hariIniJakarta = '2026-09-27';

        $slot = SlotJadwal::create([
            'tanggal' => $hariIniJakarta,
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:00',
            'kapasitas' => 3,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->assertTrue(
            SlotJadwal::tersedia()->whereKey($slot->id_slot)->exists(),
            'Slot pukul 08:00 hari ini harus lolos gate saat sekarang 02:00 WIB.',
        );

        $this->assertSame(
            $hariIniJakarta,
            WaktuBisnis::tanggalHariIni(),
            'Tanggal bisnis harus 27/09 meski UTC masih 26/09.',
        );
    }

    /**
     * Slot yang jamnya sudah lewat di hari yang sama harus tertutup bagi
     * pelanggan, meski tanggalnya hari ini.
     */
    public function test_slot_hari_ini_yang_jamnya_lewat_tertutup_bagi_pelanggan(): void
    {
        $this->travelTo(Carbon::parse('2026-09-27 13:00:00', WaktuBisnis::timezone()));

        $lewat = SlotJadwal::create([
            'tanggal' => '2026-09-27',
            'jam_mulai' => '09:00',
            'jam_selesai' => '11:00',
            'kapasitas' => 3,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $nanti = SlotJadwal::create([
            'tanggal' => '2026-09-27',
            'jam_mulai' => '15:00',
            'jam_selesai' => '17:00',
            'kapasitas' => 3,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->assertFalse(
            SlotJadwal::tersedia()->whereKey($lewat->id_slot)->exists(),
            'Slot 09:00 sudah lewat saat sekarang 13:00 — harus tertutup.',
        );
        $this->assertTrue(
            SlotJadwal::tersedia()->whereKey($nanti->id_slot)->exists(),
            'Slot 15:00 belum lewat — harus tetap terbuka.',
        );

        $this->assertSame(SlotJadwal::ALASAN_LEWAT, $lewat->fresh()->alasanTidakTersedia());
        $this->assertNull($nanti->fresh()->alasanTidakTersedia());
    }
}
