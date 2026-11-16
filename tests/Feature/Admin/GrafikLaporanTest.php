<?php

namespace Tests\Feature\Admin;

use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GrafikLaporanTest extends TestCase
{
    use RefreshDatabase;

    public function test_grafik_mengikuti_tanggal_bayar_dan_item_disetujui(): void
    {
        Carbon::setTestNow('2026-09-30 12:00:00');
        $pemilik = User::factory()->pemilik()->create();
        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = Mobil::create(['id_pelanggan' => $pelanggan->id_pelanggan, 'plat_nomor' => 'B 1234 XX', 'merk' => 'Toyota', 'tipe' => 'Avanza', 'tahun' => 2020]);
        $pesanan = Pesanan::create(['kode_pesanan' => 'PMM-001', 'id_pelanggan' => $pelanggan->id_pelanggan, 'id_mobil' => $mobil->id_mobil, 'status' => 'selesai', 'total_biaya' => 125000, 'keluhan' => 'Mesin bergetar', 'waktu_pesan' => '2026-09-10 03:00:00']);
        $layanan = DB::table('tb_jenis_layanan')->insertGetId(['nama_layanan' => 'Servis', 'kategori' => 'mesin', 'harga_jasa' => 100000]);
        $sparepart = DB::table('tb_sparepart')->insertGetId(['nama' => 'Busi', 'satuan' => 'buah', 'harga' => 25000, 'stok' => 20, 'stok_minimal' => 1]);
        DB::table('tb_detail_layanan')->insert(['id_pesanan' => $pesanan->id_pesanan, 'id_layanan' => $layanan, 'jumlah' => 1, 'harga_jasa' => 100000, 'subtotal' => 100000, 'status_persetujuan' => 'disetujui']);
        DB::table('tb_detail_sparepart')->insert(['id_pesanan' => $pesanan->id_pesanan, 'id_sparepart' => $sparepart, 'jumlah' => 1, 'harga' => 25000, 'subtotal' => 25000, 'status_persetujuan' => 'disetujui', 'created_at' => '2026-09-11 03:00:00']);
        DB::table('tb_detail_sparepart')->insert(['id_pesanan' => $pesanan->id_pesanan, 'id_sparepart' => $sparepart, 'jumlah' => 10, 'harga' => 25000, 'subtotal' => 250000, 'status_persetujuan' => 'ditolak', 'created_at' => '2026-09-11 03:00:00']);
        $metode = DB::table('tb_metode_bayar')->insertGetId(['nama_metode' => 'Tunai', 'jenis' => 'tunai']);
        DB::table('tb_pembayaran')->insert(['id_pesanan' => $pesanan->id_pesanan, 'id_metode' => $metode, 'jumlah' => 125000, 'status_bayar' => 'lunas', 'waktu_bayar' => '2026-09-12 03:00:00']);
        DB::table('tb_riwayat_status')->insert(['id_pesanan' => $pesanan->id_pesanan, 'status' => 'selesai', 'waktu' => '2026-09-11 03:00:00']);

        $this->actingAs($pemilik)->get('/admin/laporan?mulai=2026-09-10&selesai=2026-09-12')->assertOk()
            ->assertViewHas('grafik', fn (array $g) => $g['harian'][0]['pesanan'] === 1 && $g['harian'][1]['selesai'] === 1 && $g['harian'][2]['jasa'] == 100000 && $g['harian'][2]['sparepart'] == 25000 && $g['sparepart'][0]['jumlah'] === 1);
        DB::table('tb_pembayaran')->update(['status_bayar' => 'menunggu']);
        $this->actingAs($pemilik)->get('/admin/laporan?mulai=2026-09-10&selesai=2026-09-12')->assertOk()
            ->assertViewHas('grafik', fn (array $g) => $g['harian'][2]['jasa'] == 0 && $g['harian'][2]['sparepart'] == 0);
        Carbon::setTestNow();
    }

    public function test_grafik_kosong_untuk_periode_tanpa_data(): void
    {
        Carbon::setTestNow('2026-09-30 12:00:00');
        $this->actingAs(User::factory()->pemilik()->create())->get('/admin/laporan?mulai=2026-09-01&selesai=2026-09-02')->assertOk()
            ->assertViewHas('grafik', fn (array $g) => $g['sparepart'] === [] && array_sum(array_column($g['harian'], 'pesanan')) === 0)
            ->assertSee('Tidak ada data pada periode ini.');
        Carbon::setTestNow();
    }
}
