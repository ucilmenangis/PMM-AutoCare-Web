<?php

namespace Tests\Feature\Admin;

use App\Models\GerakanStok;
use App\Models\Pemasok;
use App\Models\Pembelian;
use App\Models\Sparepart;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pembelian sparepart: stok bertambah, harga rata-rata dihitung, kartu stok
 * tercatat, utang dan pembatalan dijaga.
 */
class PembelianTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $pemilik;

    private Pemasok $pemasok;

    private Sparepart $sparepart;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-01 05:00:00', 'UTC'));

        $this->admin = User::factory()->admin()->create();
        $this->pemilik = User::factory()->pemilik()->create();

        $this->pemasok = Pemasok::create([
            'nama' => 'Toko Oli Jaya',
            'no_hp' => '081234567890',
            'aktif' => true,
        ]);

        $this->sparepart = Sparepart::create([
            'nama' => 'Busi Iridium',
            'satuan' => 'pcs',
            'harga' => 75000,
            'harga_beli' => 15000,
            'stok' => 10,
            'stok_minimal' => 5,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_catat_pembelian_menambah_stok_dan_harga_rata_rata(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.pembelian.store'), [
                'id_pemasok' => $this->pemasok->id_pemasok,
                'tanggal' => '2026-11-30',
                'status_bayar' => 'tunai',
                'items' => [
                    [
                        'id_sparepart' => $this->sparepart->id_sparepart,
                        'jumlah' => 10,
                        'harga_beli' => 20000,
                    ],
                ],
            ])
            ->assertRedirect();

        $segar = $this->sparepart->fresh();
        $this->assertSame(20, $segar->stok);
        // ((10 × 15.000) + (10 × 20.000)) ÷ 20 = 17.500
        $this->assertSame('17500.00', $segar->harga_beli);

        $pembelian = Pembelian::sole();
        $this->assertSame('PBL-20261130-001', $pembelian->kode_pembelian);
        $this->assertSame('200000.00', $pembelian->total);

        $this->assertDatabaseHas('tb_gerakan_stok', [
            'id_sparepart' => $this->sparepart->id_sparepart,
            'jenis' => GerakanStok::JENIS_MASUK,
            'jumlah' => 10,
            'stok_sebelum' => 10,
            'stok_sesudah' => 20,
        ]);
    }

    public function test_harga_rata_rata_memakai_harga_masuk_saat_stok_nol(): void
    {
        $habis = Sparepart::create([
            'nama' => 'Kabel Busi',
            'satuan' => 'set',
            'harga' => 120000,
            'harga_beli' => 0,
            'stok' => 0,
            'stok_minimal' => 3,
        ]);

        $this->actingAs($this->admin)->post(route('admin.pembelian.store'), [
            'id_pemasok' => $this->pemasok->id_pemasok,
            'tanggal' => '2026-12-01',
            'status_bayar' => 'tunai',
            'items' => [
                ['id_sparepart' => $habis->id_sparepart, 'jumlah' => 5, 'harga_beli' => 80000],
            ],
        ])->assertRedirect();

        $this->assertSame('80000.00', $habis->fresh()->harga_beli);
    }

    public function test_utang_wajib_punya_jatuh_tempo(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.pembelian.store'), [
                'id_pemasok' => $this->pemasok->id_pemasok,
                'tanggal' => '2026-12-01',
                'status_bayar' => Pembelian::STATUS_UTANG,
                'items' => [
                    ['id_sparepart' => $this->sparepart->id_sparepart, 'jumlah' => 1, 'harga_beli' => 10000],
                ],
            ])
            ->assertSessionHasErrors('jatuh_tempo');

        $this->assertSame(0, Pembelian::count());
    }

    public function test_sparepart_ganda_dalam_satu_nota_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.pembelian.store'), [
                'id_pemasok' => $this->pemasok->id_pemasok,
                'tanggal' => '2026-12-01',
                'status_bayar' => 'tunai',
                'items' => [
                    ['id_sparepart' => $this->sparepart->id_sparepart, 'jumlah' => 1, 'harga_beli' => 10000],
                    ['id_sparepart' => $this->sparepart->id_sparepart, 'jumlah' => 2, 'harga_beli' => 10000],
                ],
            ])
            ->assertSessionHasErrors('items');

        $this->assertSame(10, $this->sparepart->fresh()->stok);
    }

    public function test_batal_pembelian_mengembalikan_stok(): void
    {
        $pembelian = $this->catatPembelian(4);

        $this->actingAs($this->admin)
            ->delete(route('admin.pembelian.destroy', $pembelian), [
                'alasan' => 'Salah input nota dari pemasok',
            ])
            ->assertRedirect();

        $this->assertSame(10, $this->sparepart->fresh()->stok);
        $this->assertNotNull($pembelian->fresh()->dibatalkan_at);

        $this->assertDatabaseHas('tb_gerakan_stok', [
            'id_sparepart' => $this->sparepart->id_sparepart,
            'jenis' => GerakanStok::JENIS_KOREKSI,
            'jumlah' => 4,
            'stok_sesudah' => 10,
        ]);
    }

    public function test_batal_ditolak_bila_stok_sudah_terpakai(): void
    {
        $pembelian = $this->catatPembelian(10);
        $this->sparepart->update(['stok' => 5]);

        $this->actingAs($this->admin)
            ->delete(route('admin.pembelian.destroy', $pembelian), [
                'alasan' => 'Ingin membatalkan pembelian kemarin',
            ])
            ->assertSessionHas('gagal');

        $this->assertNull($pembelian->fresh()->dibatalkan_at);
        $this->assertSame(5, $this->sparepart->fresh()->stok);
    }

    public function test_tandai_lunas_idempoten(): void
    {
        $pembelian = $this->catatPembelian(2, Pembelian::STATUS_UTANG);

        $this->actingAs($this->admin)
            ->patch(route('admin.pembelian.lunas', $pembelian))
            ->assertRedirect();

        $pertama = $pembelian->fresh()->dibayar_at;
        $this->assertNotNull($pertama);

        Carbon::setTestNow(Carbon::parse('2026-12-02 05:00:00', 'UTC'));
        $this->actingAs($this->admin)->patch(route('admin.pembelian.lunas', $pembelian));

        $this->assertEquals($pertama, $pembelian->fresh()->dibayar_at);
    }

    public function test_pemilik_tidak_bisa_mencatat_pembelian(): void
    {
        $this->actingAs($this->pemilik)
            ->post(route('admin.pembelian.store'), [
                'id_pemasok' => $this->pemasok->id_pemasok,
                'tanggal' => '2026-12-01',
                'status_bayar' => 'tunai',
                'items' => [
                    ['id_sparepart' => $this->sparepart->id_sparepart, 'jumlah' => 1, 'harga_beli' => 10000],
                ],
            ])
            ->assertForbidden();
    }

    public function test_koreksi_stok_mencatat_gerakan_dan_alasan(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('admin.sparepart.koreksi-stok', $this->sparepart), [
                'stok' => 7,
                'alasan' => 'Hasil stok opname bulan Desember',
            ])
            ->assertRedirect();

        $this->assertSame(7, $this->sparepart->fresh()->stok);

        $this->assertDatabaseHas('tb_gerakan_stok', [
            'id_sparepart' => $this->sparepart->id_sparepart,
            'jenis' => GerakanStok::JENIS_KOREKSI,
            'stok_sebelum' => 10,
            'stok_sesudah' => 7,
            'keterangan' => 'Hasil stok opname bulan Desember',
        ]);
    }

    public function test_koreksi_stok_tanpa_alasan_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('admin.sparepart.koreksi-stok', $this->sparepart), ['stok' => 7])
            ->assertSessionHasErrors('alasan');

        $this->assertSame(10, $this->sparepart->fresh()->stok);
    }

    public function test_saran_pembelian_menampilkan_item_di_bawah_minimal(): void
    {
        Sparepart::create([
            'nama' => 'Minyak Rem DOT 4',
            'satuan' => 'botol',
            'harga' => 55000,
            'harga_beli' => 40000,
            'stok' => 3,
            'stok_minimal' => 5,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.pembelian.saran'))
            ->assertOk()
            ->assertSee('Minyak Rem DOT 4')
            ->assertDontSee('Busi Iridium');
    }

    public function test_halaman_pembelian_dapat_dibuka(): void
    {
        $pembelian = $this->catatPembelian(2);

        $this->actingAs($this->admin)->get(route('admin.pembelian.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.pembelian.create'))
            ->assertOk()
            ->assertSee('Tambah Item')
            ->assertSee('Tambah item lain')
            ->assertSee('Hapus item ini');
        $this->actingAs($this->admin)->get(route('admin.pembelian.show', $pembelian))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.pemasok.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.sparepart.kartu-stok', $this->sparepart))->assertOk();

        // Pemilik hanya membaca.
        $this->actingAs($this->pemilik)->get(route('admin.pembelian.index'))->assertOk();
        $this->actingAs($this->pemilik)->get(route('admin.pembelian.create'))->assertForbidden();
    }

    public function test_database_menolak_sparepart_ganda_pada_satu_nota(): void
    {
        $pembelian = $this->catatPembelian(1);

        $this->expectException(QueryException::class);

        DB::table('tb_pembelian_detail')->insert([
            'id_pembelian' => $pembelian->id_pembelian,
            'id_sparepart' => $this->sparepart->id_sparepart,
            'jumlah' => 1,
            'harga_beli' => 20000,
            'subtotal' => 20000,
            'stok_sebelum' => 0,
            'stok_sesudah' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function catatPembelian(int $jumlah, string $status = Pembelian::STATUS_TUNAI): Pembelian
    {
        $this->actingAs($this->admin)->post(route('admin.pembelian.store'), [
            'id_pemasok' => $this->pemasok->id_pemasok,
            'tanggal' => '2026-11-30',
            'status_bayar' => $status,
            'jatuh_tempo' => $status === Pembelian::STATUS_UTANG ? '2026-12-10' : null,
            'items' => [
                [
                    'id_sparepart' => $this->sparepart->id_sparepart,
                    'jumlah' => $jumlah,
                    'harga_beli' => 20000,
                ],
            ],
        ])->assertRedirect();

        return Pembelian::latest('id_pembelian')->firstOrFail();
    }
}
