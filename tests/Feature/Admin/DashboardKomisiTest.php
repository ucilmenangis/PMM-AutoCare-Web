<?php

namespace Tests\Feature\Admin;

use App\Models\Pemasok;
use App\Models\Pembelian;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kartu komisi pemasok di dashboard: persen × total pembelian bulan berjalan,
 * nota batal dan bulan lain tidak dihitung.
 */
class DashboardKomisiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-15 05:00:00', 'UTC'));

        $this->admin = User::factory()->admin()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_komisi_dihitung_dari_pembelian_bulan_berjalan(): void
    {
        $pemasok = Pemasok::create([
            'nama' => 'Toko Oli Jaya',
            'komisi_persen' => 10,
            'aktif' => true,
        ]);
        $tanpaKomisi = Pemasok::create(['nama' => 'Toko Tanpa Komisi', 'komisi_persen' => 0, 'aktif' => true]);

        $this->pembelian($pemasok, 100000, '2026-12-05');
        $this->pembelian($pemasok, 50000, '2026-11-20');
        $this->pembelian($pemasok, 30000, '2026-12-08', dibatalkan: true);
        $this->pembelian($tanpaKomisi, 200000, '2026-12-06');

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Komisi Pemasok')
            ->assertSee('Toko Oli Jaya')
            ->assertSee('Rp 10.000')
            ->assertViewHas('komisiPemasok', function (array $komisi): bool {
                return $komisi['total'] === 10000.0
                    && $komisi['jumlah_pemasok'] === 1
                    && $komisi['per_pemasok'][0]['persen'] === 10.0;
            });
    }

    private function pembelian(Pemasok $pemasok, float $total, string $tanggal, bool $dibatalkan = false): void
    {
        static $urut = 0;
        $urut++;

        Pembelian::create([
            'kode_pembelian' => 'PBL-'.str_replace('-', '', $tanggal).'-'.str_pad((string) $urut, 3, '0', STR_PAD_LEFT),
            'id_pemasok' => $pemasok->id_pemasok,
            'tanggal' => $tanggal,
            'status_bayar' => Pembelian::STATUS_TUNAI,
            'total' => $total,
            'dibatalkan_at' => $dibatalkan ? '2026-12-09 03:00:00' : null,
            'alasan_batal' => $dibatalkan ? 'Salah input nota' : null,
        ]);
    }
}
