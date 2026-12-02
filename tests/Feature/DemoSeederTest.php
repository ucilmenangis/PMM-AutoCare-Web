<?php

namespace Tests\Feature;

use App\Models\Pesanan;
use App\Support\WaktuBisnis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Data demo: enam pesanan menunggu untuk alur verifikasi, enam selesai agar
 * kartu, grafik, laporan, dan margin sparepart dashboard terisi.
 */
class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_komposisi_pesanan_demo(): void
    {
        $this->seed();

        $this->assertSame(6, Pesanan::where('status', Pesanan::STATUS_MENUNGGU)->count());
        $this->assertSame(6, Pesanan::where('status', Pesanan::STATUS_SELESAI)->count());
        $this->assertSame(0, Pesanan::whereNotIn('status', [
            Pesanan::STATUS_MENUNGGU,
            Pesanan::STATUS_SELESAI,
        ])->count());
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

        foreach (Pesanan::with(['detailLayanan', 'detailSparepart'])->get() as $pesanan) {
            $this->assertNotEmpty($pesanan->detailLayanan, "Pesanan {$pesanan->kode_pesanan} tanpa layanan.");
            $this->assertGreaterThanOrEqual(1, $pesanan->riwayatStatus()->count());

            $jumlahDetail = (float) $pesanan->detailLayanan->sum('subtotal')
                + (float) $pesanan->detailSparepart->sum('subtotal');
            $this->assertEquals($jumlahDetail, (float) $pesanan->total_biaya);
        }
    }

    public function test_jadwal_booking_demo_berada_pada_hari_seed_atau_besok(): void
    {
        $this->seed();

        $hariIni = WaktuBisnis::hariIni();
        $boleh = [$hariIni->toDateString(), $hariIni->copy()->addDay()->toDateString()];

        $denganSlot = Pesanan::with('slot')->whereNotNull('id_slot')->get();
        $this->assertNotEmpty($denganSlot);

        foreach ($denganSlot as $pesanan) {
            $this->assertContains($pesanan->slot->tanggal->toDateString(), $boleh);
            // Slot yang sudah lewat akan ditolak saat Terima, jadi seeder
            // hanya boleh memakai slot yang belum mulai.
            $this->assertTrue(
                WaktuBisnis::gabung($pesanan->slot->tanggal, $pesanan->slot->jam_mulai)->isFuture(),
            );
        }
    }

    public function test_pesanan_selesai_punya_pembayaran_dan_pengerjaan(): void
    {
        $this->seed();

        $this->assertSame(6, Pesanan::where('status', Pesanan::STATUS_SELESAI)->count());
        $this->assertDatabaseCount('tb_pembayaran', 6);
        $this->assertDatabaseCount('tb_pengerjaan', 6);
    }

    public function test_pesanan_selesai_memakai_sparepart_beragam_untuk_margin(): void
    {
        $this->seed();

        $jenisDipakai = Pesanan::where('status', Pesanan::STATUS_SELESAI)
            ->with('detailSparepart')
            ->get()
            ->flatMap(fn (Pesanan $pesanan) => $pesanan->detailSparepart->pluck('id_sparepart'))
            ->unique();

        // Enam pesanan selesai harus memakai lebih dari satu barang agar
        // daftar margin per sparepart di dashboard berisi beberapa baris.
        $this->assertGreaterThan(1, $jenisDipakai->count());
    }

    public function test_seeder_mekanik_menyiapkan_tujuh_mekanik(): void
    {
        $this->seed();

        $this->assertDatabaseCount('tb_mekanik', 7);
        $this->assertDatabaseHas('tb_mekanik', ['nama' => 'Rudi Hartono']);
        $this->assertDatabaseHas('tb_mekanik', ['nama' => 'Fajar Nugroho']);
        $this->assertDatabaseHas('tb_mekanik', ['nama' => 'Doni Saputra']);
    }
}
