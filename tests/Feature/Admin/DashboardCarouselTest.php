<?php

namespace Tests\Feature\Admin;

use App\Models\Pemasok;
use App\Models\Pembelian;
use App\Models\Sparepart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Panel Perlu Tindakan tampil sebagai carousel yang berganti tiap 8 detik.
 */
class DashboardCarouselTest extends TestCase
{
    use RefreshDatabase;

    public function test_panel_tindakan_menjadi_carousel_delapan_detik(): void
    {
        $admin = User::factory()->admin()->create();
        $pemasok = Pemasok::create(['nama' => 'Toko Oli Jaya', 'komisi_persen' => 10, 'aktif' => true]);

        // Dua pemicu tindakan: stok kritis dan utang jatuh tempo.
        Sparepart::create([
            'nama' => 'Kabel Busi', 'satuan' => 'set', 'harga' => 120000,
            'harga_beli' => 80000, 'stok' => 0, 'stok_minimal' => 3,
        ]);
        Pembelian::create([
            'kode_pembelian' => 'PBL-20261201-001',
            'id_pemasok' => $pemasok->id_pemasok,
            'tanggal' => '2026-12-01',
            'status_bayar' => Pembelian::STATUS_UTANG,
            'jatuh_tempo' => '2026-12-10',
            'total' => 50000,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('data-carousel-tindakan', false)
            ->assertSee('data-interval="8000"', false)
            ->assertSee('data-dot', false);
    }
}
