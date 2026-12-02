<?php

namespace Tests\Feature\Admin;

use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\Sparepart;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Komisi sparepart di dashboard dihitung sistem: (harga jual saat dipakai −
 * harga beli rata-rata) × unit yang disetujui pada bulan berjalan.
 */
class DashboardKomisiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Pesanan $pesanan;

    private Sparepart $sparepart;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-15 05:00:00', 'UTC'));

        $this->admin = User::factory()->admin()->create();
        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'plat_nomor' => 'N 1234 AB',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2020,
        ]);

        $this->pesanan = Pesanan::create([
            'kode_pesanan' => 'PMM-20261210-001',
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'keluhan' => 'Servis rutin.',
            'status' => Pesanan::STATUS_SELESAI,
            'total_biaya' => 200000,
            'waktu_pesan' => '2026-12-10 03:00:00',
        ]);

        $this->sparepart = Sparepart::create([
            'nama' => 'Busi Iridium',
            'satuan' => 'pcs',
            'harga' => 100000,
            'harga_beli' => 60000,
            'stok' => 10,
            'stok_minimal' => 2,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_komisi_dihitung_dari_selisih_harga_jual_dan_beli(): void
    {
        $this->detail($this->pesanan, 2, 100000, 200000, '2026-12-11 03:00:00');

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Komisi Sparepart')
            ->assertSee('Busi Iridium')
            ->assertSee('Rp 80.000')
            ->assertViewHas('komisiSparepart', function (array $komisi): bool {
                return $komisi['total'] === 80000.0
                    && $komisi['unit'] === 2
                    && $komisi['per_item'][0]['margin'] === 80000.0
                    && $komisi['per_item'][0]['penjualan'] === 200000.0;
            });
    }

    public function test_komisi_mengabaikan_bulan_lain_dan_pesanan_dibatalkan(): void
    {
        $this->detail($this->pesanan, 1, 100000, 100000, '2026-11-20 03:00:00');

        $dibatalkan = Pesanan::create([
            'kode_pesanan' => 'PMM-20261210-002',
            'id_pelanggan' => $this->pesanan->id_pelanggan,
            'id_mobil' => $this->pesanan->id_mobil,
            'keluhan' => 'Batal.',
            'status' => Pesanan::STATUS_DIBATALKAN,
            'total_biaya' => 0,
            'waktu_pesan' => '2026-12-12 03:00:00',
        ]);
        $this->detail($dibatalkan, 5, 100000, 500000, '2026-12-12 03:00:00');

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Belum ada pemakaian sparepart')
            ->assertViewHas('komisiSparepart', fn (array $komisi): bool => $komisi['total'] === 0.0);
    }

    private function detail(Pesanan $pesanan, int $jumlah, float $harga, float $subtotal, string $createdAt): void
    {
        DB::table('tb_detail_sparepart')->insert([
            'id_pesanan' => $pesanan->id_pesanan,
            'id_sparepart' => $this->sparepart->id_sparepart,
            'jumlah' => $jumlah,
            'harga' => $harga,
            'subtotal' => $subtotal,
            'status_persetujuan' => 'disetujui',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
