<?php

namespace Tests\Feature;

use App\Models\Pesanan;
use App\Support\WaktuBisnis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Data demo disederhanakan: semua pesanan berstatus menunggu agar admin bisa
 * mencoba alur verifikasi satu per satu saat demo.
 */
class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_semua_pesanan_demo_berstatus_menunggu(): void
    {
        $this->seed();

        $this->assertGreaterThan(0, Pesanan::count());
        $this->assertSame(0, Pesanan::where('status', '!=', Pesanan::STATUS_MENUNGGU)->count());
    }

    public function test_satu_mobil_hanya_punya_satu_pesanan_aktif(): void
    {
        $this->seed();

        $this->assertFalse(Pesanan::whereIn('status', Pesanan::STATUS_AKTIF)
            ->selectRaw('id_mobil, count(*) as jumlah')
            ->groupBy('id_mobil')->havingRaw('count(*) > 1')->exists());
    }

    public function test_setiap_pesanan_punya_layanan_riwayat_dan_total_cocok(): void
    {
        $this->seed();

        foreach (Pesanan::with('detailLayanan')->get() as $pesanan) {
            $this->assertNotEmpty($pesanan->detailLayanan, "Pesanan {$pesanan->kode_pesanan} tanpa layanan.");
            $this->assertSame(1, $pesanan->riwayatStatus()->count());
            $this->assertEquals(
                (float) $pesanan->detailLayanan->sum('subtotal'),
                (float) $pesanan->total_biaya,
            );
        }
    }

    public function test_jadwal_booking_demo_berada_pada_hari_seed(): void
    {
        $this->seed();

        $hariIni = WaktuBisnis::hariIni();
        $boleh = [$hariIni->toDateString(), $hariIni->copy()->addDay()->toDateString()];

        foreach (Pesanan::with('slot')->whereNotNull('id_slot')->get() as $pesanan) {
            $this->assertContains($pesanan->slot->tanggal->toDateString(), $boleh);
            // Slot yang sudah lewat akan ditolak saat Terima, jadi seeder
            // hanya boleh memakai slot yang belum mulai.
            $this->assertTrue(
                WaktuBisnis::gabung($pesanan->slot->tanggal, $pesanan->slot->jam_mulai)->isFuture(),
            );
        }
    }

    public function test_seeder_mekanik_menyiapkan_tujuh_mekanik(): void
    {
        $this->seed();

        $this->assertDatabaseCount('tb_mekanik', 7);
        $this->assertDatabaseHas('tb_mekanik', ['nama' => 'Rudi Hartono']);
        $this->assertDatabaseHas('tb_mekanik', ['nama' => 'Fajar Nugroho']);
        $this->assertDatabaseHas('tb_mekanik', ['nama' => 'Doni Saputra']);
    }

    public function test_seeder_tidak_membuat_pembayaran_atau_pengerjaan(): void
    {
        $this->seed();

        $this->assertDatabaseCount('tb_pembayaran', 0);
        $this->assertDatabaseCount('tb_pengerjaan', 0);
    }
}
