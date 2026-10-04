<?php

namespace Tests\Feature\Admin;

use App\Models\Mekanik;
use App\Models\SlotJadwal;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SlotOtomatisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 03:00 UTC = 10:00 WIB.
        Carbon::setTestNow(Carbon::parse('2026-09-22 03:00:00', 'UTC'));

        // Template bawaan: 5 slot × 120 menit, disusun dari jam buka 08:30
        // sampai jam tutup 17:30. Slot terakhir dipangkas di jam tutup.
        config([
            'app.jam_buka' => '08:30:00',
            'app.jam_tutup' => '17:30:00',
            'app.template_slot_harian' => 5,
            'app.template_slot_durasi' => 120,
        ]);

        foreach (range(1, 3) as $i) {
            Mekanik::create(['nama' => "Mekanik Uji {$i}", 'spesialis' => 'Umum', 'no_hp' => '08123456789'.$i]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Jadwal hari itu selalu dibuat penuh walau jamnya sudah lewat.
     * Slot lewat tetap tertutup bagi pelanggan lewat gate, tapi tabel
     * admin tidak pernah kosong.
     */
    public function test_membuat_slot_dari_template_dan_aman_dijalankan_ulang(): void
    {
        $this->artisan('slot:buat-otomatis')->assertSuccessful();
        $this->artisan('slot:buat-otomatis')->assertSuccessful();

        // Template 5 slot/hari, hari ini dibuat semua walau 08:30 sudah lewat.
        $this->assertSame(5, SlotJadwal::whereDate('tanggal', '2026-09-22')->count());
        $this->assertSame(0, SlotJadwal::whereDate('tanggal', '2026-09-23')->count());
        $this->assertSame(0, SlotJadwal::where('kapasitas', '!=', 3)->count());
    }

    /**
     * Slot dibagi berurutan dari jam buka; slot terakhir dipangkas
     * tepat di jam tutup, bukan melewatinya.
     */
    public function test_slot_dibagi_dari_jam_buka_sampai_jam_tutup(): void
    {
        // Slot besok tidak ada bila tanpa --hari. Buat slot besok
        // lewat opsi eksplisit, lalu verifikasi pembagiannya.
        $this->artisan('slot:buat-otomatis --hari=2')->assertSuccessful();

        $besok = SlotJadwal::whereDate('tanggal', '2026-09-23')
            ->orderBy('jam_mulai')
            ->get()
            ->map(fn (SlotJadwal $s) => substr($s->jam_mulai, 0, 5).'-'.substr($s->jam_selesai, 0, 5))
            ->all();

        $this->assertSame(
            ['08:30-10:30', '10:30-12:30', '12:30-14:30', '14:30-16:30', '16:30-17:30'],
            $besok,
        );
    }

    /**
     * Jumlah slot mengikuti TEMPLATE_JADWAL_HARIAN, bukan angka tetap.
     */
    public function test_jumlah_slot_mengikuti_template_env(): void
    {
        config(['app.template_slot_harian' => 3, 'app.template_slot_durasi' => 60]);

        $this->artisan('slot:buat-otomatis --hari=2')->assertSuccessful();

        $this->assertSame(3, SlotJadwal::whereDate('tanggal', '2026-09-23')->count());
        $this->assertSame(
            ['08:30-09:30', '09:30-10:30', '10:30-11:30'],
            SlotJadwal::whereDate('tanggal', '2026-09-23')
                ->orderBy('jam_mulai')
                ->get()
                ->map(fn (SlotJadwal $s) => substr($s->jam_mulai, 0, 5).'-'.substr($s->jam_selesai, 0, 5))
                ->all(),
        );
    }

    public function test_slot_buatan_admin_yang_bentrok_tidak_ditimpa(): void
    {
        $slotAdmin = SlotJadwal::create([
            'tanggal' => '2026-09-23',
            'jam_mulai' => '09:00',
            'jam_selesai' => '10:00',
            'kapasitas' => 1,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DITUTUP,
        ]);

        $this->artisan('slot:buat-otomatis --hari=2')->assertSuccessful();

        // 5 template + 1 slot admin (09:00-10:00 tidak bentrok dengan
        // 08:30-10:30? bentrok, jadi slot admin MENGGANTIKAN slot 08:30).
        $this->assertSame(5, SlotJadwal::whereDate('tanggal', '2026-09-23')->count());
        $this->assertSame(0, SlotJadwal::whereDate('tanggal', '2026-09-23')->where('jam_mulai', 'like', '08:30%')->count());
        $this->assertSame(SlotJadwal::STATUS_DITUTUP, $slotAdmin->fresh()->status);
    }
}
