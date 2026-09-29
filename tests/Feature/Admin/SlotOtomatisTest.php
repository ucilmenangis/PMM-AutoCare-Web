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

        // 03:00 UTC = 10:00 WIB, slot 08:30 hari ini sudah lewat.
        Carbon::setTestNow(Carbon::parse('2026-09-22 03:00:00', 'UTC'));

        foreach (range(1, 3) as $i) {
            Mekanik::create(['nama' => "Mekanik Uji {$i}", 'spesialis' => 'Umum', 'no_hp' => '08123456789'.$i]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_membuat_slot_dari_template_dan_aman_dijalankan_ulang(): void
    {
        $this->artisan('slot:buat-otomatis --hari=2')->assertSuccessful();
        $this->artisan('slot:buat-otomatis --hari=2')->assertSuccessful();

        // Hari ini 3 slot (08:30 sudah lewat), besok 4 slot.
        $this->assertSame(3, SlotJadwal::whereDate('tanggal', '2026-09-22')->count());
        $this->assertSame(4, SlotJadwal::whereDate('tanggal', '2026-09-23')->count());
        $this->assertSame(0, SlotJadwal::where('kapasitas', '!=', 3)->count());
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

        $this->assertSame(4, SlotJadwal::whereDate('tanggal', '2026-09-23')->count());
        $this->assertSame(0, SlotJadwal::whereDate('tanggal', '2026-09-23')->where('jam_mulai', 'like', '08:30%')->count());
        $this->assertSame(SlotJadwal::STATUS_DITUTUP, $slotAdmin->fresh()->status);
    }
}
