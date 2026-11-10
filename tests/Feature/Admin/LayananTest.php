<?php

namespace Tests\Feature\Admin;

use App\Models\JenisLayanan;
use App\Models\Mekanik;
use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Menu Layanan: kelola nama, kategori, harga jasa, dan estimasi dari panel web.
 */
class LayananTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        Mekanik::buat(['nama' => 'Andi Wijaya', 'no_hp' => '081255500011', 'aktif' => true], ['kaki-kaki']);
    }

    /** @param  array<string, mixed>  $ganti */
    private function data(array $ganti = []): array
    {
        return [
            'nama_layanan' => 'Servis Rem',
            'kategori' => 'kaki-kaki',
            'harga_jasa' => 120000,
            'estimasi_menit' => 60,
            'aktif' => 1,
            ...$ganti,
        ];
    }

    private function simpan(array $ganti = [], ?User $sebagai = null): TestResponse
    {
        return $this->actingAs($sebagai ?? $this->admin)->postJson(route('admin.layanan.store'), $this->data($ganti));
    }

    private function pesananDengan(JenisLayanan $layanan): Pesanan
    {
        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->id_pelanggan, 'plat_nomor' => 'N 1234 AB', 'merk' => 'Toyota', 'tipe' => 'Avanza', 'tahun' => 2018,
        ]);
        $pesanan = Pesanan::create([
            'kode_pesanan' => 'PMM-20261101-001', 'id_pelanggan' => $pelanggan->id_pelanggan, 'id_mobil' => $mobil->id_mobil,
            'keluhan' => 'Rem bunyi saat berhenti.', 'status' => Pesanan::STATUS_SELESAI, 'total_biaya' => 120000, 'waktu_pesan' => now(),
        ]);
        $pesanan->detailLayanan()->create([
            'id_layanan' => $layanan->id_layanan, 'jumlah' => 1, 'harga_jasa' => 120000, 'subtotal' => 120000,
        ]);

        return $pesanan;
    }

    public function test_admin_menambah_dan_mengubah_layanan(): void
    {
        $this->simpan(['nama_layanan' => '  Servis   Rem  '])->assertOk();

        $layanan = JenisLayanan::firstOrFail();
        $this->assertSame('Servis Rem', $layanan->nama_layanan);

        $this->actingAs($this->admin)
            ->putJson(route('admin.layanan.update', $layanan), $this->data(['harga_jasa' => 150000, 'estimasi_menit' => 90]))
            ->assertOk();

        $this->assertEquals(150000, $layanan->fresh()->harga_jasa);
        $this->assertSame(90, $layanan->fresh()->estimasi_menit);
    }

    public function test_input_tidak_wajar_ditolak(): void
    {
        foreach ([
            ['kategori', 'tidak ada'],
            ['harga_jasa', 999],
            ['harga_jasa', 50000001],
            ['estimasi_menit', 14],
            ['estimasi_menit', 2881],
            ['nama_layanan', '<script>x</script>'],
        ] as [$kolom, $nilai]) {
            $this->simpan([$kolom => $nilai])->assertStatus(422)->assertJsonValidationErrors($kolom);
        }

        $this->assertSame(0, JenisLayanan::count());
    }

    public function test_nama_sama_beda_huruf_dan_spasi_ditolak(): void
    {
        $this->simpan()->assertOk();

        $this->simpan(['nama_layanan' => ' SERVIS   rem '])->assertStatus(422)->assertJsonValidationErrors('nama_layanan');
    }

    public function test_kategori_mengikuti_keahlian_mekanik_dan_kategori_lama_tetap_sah(): void
    {
        $lama = JenisLayanan::create($this->data(['nama_layanan' => 'Cuci Mobil', 'kategori' => 'body & cat']));

        $this->simpan(['nama_layanan' => 'Spooring', 'kategori' => 'kaki-kaki'])->assertOk();
        $this->simpan(['nama_layanan' => 'Ganti Oli', 'kategori' => 'perawatan rutin'])->assertOk();
        $this->actingAs($this->admin)->putJson(route('admin.layanan.update', $lama), $this->data([
            'nama_layanan' => 'Cuci Mobil', 'kategori' => 'body & cat', 'harga_jasa' => 95000,
        ]))->assertOk();
    }

    public function test_layanan_yang_sudah_dipesan_tidak_dapat_dihapus(): void
    {
        $layanan = JenisLayanan::create($this->data());
        $this->pesananDengan($layanan);

        $this->actingAs($this->admin)->deleteJson(route('admin.layanan.destroy', $layanan))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('tb_jenis_layanan', ['id_layanan' => $layanan->id_layanan]);
    }

    public function test_layanan_yang_belum_dipesan_dapat_dihapus(): void
    {
        $layanan = JenisLayanan::create($this->data());

        $this->actingAs($this->admin)->deleteJson(route('admin.layanan.destroy', $layanan))->assertOk();

        $this->assertDatabaseMissing('tb_jenis_layanan', ['id_layanan' => $layanan->id_layanan]);
    }

    public function test_harga_baru_tidak_mengubah_pesanan_lama(): void
    {
        $layanan = JenisLayanan::create($this->data());
        $pesanan = $this->pesananDengan($layanan);

        $this->actingAs($this->admin)
            ->putJson(route('admin.layanan.update', $layanan), $this->data(['harga_jasa' => 200000]))
            ->assertOk();

        $this->assertEquals(120000, $pesanan->detailLayanan()->first()->harga_jasa);
        $this->assertEquals(120000, $pesanan->fresh()->total_biaya);
    }

    public function test_layanan_nonaktif_tidak_bisa_dipesan_dari_aplikasi(): void
    {
        $layanan = JenisLayanan::create($this->data());
        $this->actingAs($this->admin)->patchJson(route('admin.layanan.toggle', $layanan))->assertOk();
        $this->assertFalse($layanan->fresh()->aktif);

        $pelanggan = User::factory()->pelanggan()->create();
        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->pelanggan->id_pelanggan, 'plat_nomor' => 'N 5678 CD', 'merk' => 'Honda', 'tipe' => 'Brio', 'tahun' => 2020,
        ]);
        $slot = SlotJadwal::create([
            'tanggal' => today()->addDay()->toDateString(), 'jam_mulai' => '08:30', 'jam_selesai' => '10:30',
            'kapasitas' => 1, 'terisi' => 0, 'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->actingAs($pelanggan)->getJson('/api/v1/layanan')
            ->assertOk()
            ->assertJsonMissing(['nama_layanan' => 'Servis Rem']);

        $this->actingAs($pelanggan)->postJson('/api/v1/pesanan', [
            'id_mobil' => $mobil->id_mobil,
            'id_slot' => $slot->id_slot,
            'keluhan' => 'Rem bunyi saat berhenti.',
            'detail_layanan' => [['id_layanan' => $layanan->id_layanan, 'jumlah' => 1]],
        ])->assertStatus(422);
    }

    public function test_pemilik_hanya_melihat(): void
    {
        $pemilik = User::factory()->pemilik()->create();
        $layanan = JenisLayanan::create($this->data());

        $this->actingAs($pemilik)->get(route('admin.layanan.index'))
            ->assertOk()
            ->assertSee('Servis Rem')
            ->assertDontSee('btn-edit-layanan');

        $this->simpan(['nama_layanan' => 'Tune Up'], $pemilik)->assertForbidden();
        $this->actingAs($pemilik)->putJson(route('admin.layanan.update', $layanan), $this->data())->assertForbidden();
        $this->actingAs($pemilik)->patchJson(route('admin.layanan.toggle', $layanan))->assertForbidden();
        $this->actingAs($pemilik)->deleteJson(route('admin.layanan.destroy', $layanan))->assertForbidden();
    }

    public function test_daftar_bisa_dicari_dan_dibagi_per_halaman(): void
    {
        foreach (range(1, 16) as $i) {
            JenisLayanan::create($this->data(['nama_layanan' => sprintf('Layanan Uji %02d', $i)]));
        }
        JenisLayanan::create($this->data(['nama_layanan' => 'Balancing', 'kategori' => 'perawatan rutin']));

        $this->actingAs($this->admin)->get(route('admin.layanan.index', ['q' => 'Uji']))
            ->assertOk()
            ->assertViewHas('layanan', fn ($daftar) => $daftar->count() === 15 && $daftar->total() === 16);

        $this->actingAs($this->admin)->get(route('admin.layanan.index', ['q' => 'tidakada']))
            ->assertOk()
            ->assertSee('tidak ditemukan');
    }
}
