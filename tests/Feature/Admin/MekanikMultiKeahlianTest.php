<?php

namespace Tests\Feature\Admin;

use App\Models\JenisLayanan;
use App\Models\Mekanik;
use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Satu mekanik punya 1 sampai 4 keahlian (tabel tb_mekanik_keahlian).
 * Rencana test ada di .docs/backend/RANCANGAN_MEKANIK_MULTI_KEAHLIAN.md bagian 10.
 */
class MekanikMultiKeahlianTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    /**
     * @param  array<int, string>  $keahlian
     */
    private function simpan(array $keahlian, string $nama = 'Andi Wijaya'): TestResponse
    {
        return $this->actingAs($this->admin)->postJson('/admin/mekanik', [
            'nama' => $nama,
            'keahlian' => $keahlian,
            'no_hp' => '081255500011',
        ]);
    }

    /**
     * @param  array<int, string>  $keahlian
     */
    private function ubah(Mekanik $mekanik, array $keahlian, bool $aktif = true): TestResponse
    {
        return $this->actingAs($this->admin)->putJson("/admin/mekanik/{$mekanik->id_mekanik}", [
            'nama' => $mekanik->nama,
            'keahlian' => $keahlian,
            'no_hp' => '081255500011',
            'aktif' => $aktif,
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function keahlianDari(Mekanik $mekanik): array
    {
        return $mekanik->fresh()->keahlian->pluck('keahlian')->all();
    }

    private function pesanan(string $status): Pesanan
    {
        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'plat_nomor' => 'N 1000 AB',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2018,
        ]);

        return Pesanan::create([
            'kode_pesanan' => 'PMM-20261101-001',
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'keluhan' => 'Mesin bergetar saat idling',
            'status' => $status,
            'total_biaya' => 0,
            'waktu_pesan' => now(),
        ]);
    }

    private function bertugas(Mekanik $mekanik): void
    {
        $this->pesanan(Pesanan::STATUS_DIKERJAKAN)
            ->pengerjaan()->create(['id_mekanik' => $mekanik->id_mekanik, 'dicatat_oleh' => $this->admin->id_user]);
    }

    public function test_dua_keahlian_tersimpan_berurutan_dan_jumlahnya_dibatasi(): void
    {
        $this->simpan(['Mesin', 'Kelistrikan'])->assertOk();
        $this->assertSame(['mesin', 'kelistrikan'], $this->keahlianDari(Mekanik::firstOrFail()));

        $this->simpan([], 'Joko Susilo')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['keahlian' => 'Pilih minimal satu keahlian mekanik.']);
        $this->simpan(['mesin', 'kelistrikan', 'kaki-kaki', 'body & cat', 'ac mobil'], 'Joko Susilo')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['keahlian' => 'Maksimal 4 keahlian per mekanik.']);
        $this->assertSame(1, Mekanik::count());
    }

    public function test_keahlian_dobel_beda_huruf_atau_spasi_ditolak_dengan_pesan(): void
    {
        $this->simpan(['Mesin', '  mesin '])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['keahlian.1' => 'Keahlian mesin dipilih dua kali.']);

        $this->assertSame(0, Mekanik::count());
    }

    public function test_keahlian_lain_memakai_ejaan_yang_sudah_ada(): void
    {
        Mekanik::buat(['nama' => 'Hendra Gunawan', 'aktif' => true], ['kaki-kaki', 'body & cat']);

        $this->simpan(['Kaki Kaki', 'Body & Cat'])->assertOk();

        $this->assertSame(['kaki-kaki', 'body & cat'], $this->keahlianDari(Mekanik::where('nama', 'Andi Wijaya')->firstOrFail()));
    }

    public function test_ubah_mengganti_seluruh_keahlian_dan_kirim_ulang_hasilnya_sama(): void
    {
        $mekanik = Mekanik::buat(['nama' => 'Andi Wijaya', 'aktif' => true], ['mesin', 'kelistrikan']);

        $this->ubah($mekanik, ['kaki-kaki'])->assertOk();
        $this->ubah($mekanik, ['kaki-kaki'])->assertOk();

        $this->assertSame(['kaki-kaki'], $this->keahlianDari($mekanik));
    }

    public function test_nonaktif_saat_bertugas_ditolak_tanpa_mengubah_keahlian(): void
    {
        $mekanik = Mekanik::buat(['nama' => 'Andi Wijaya', 'aktif' => true], 'mesin');
        $this->bertugas($mekanik);

        $this->ubah($mekanik, ['kelistrikan'], aktif: false)->assertStatus(422);

        $this->assertSame(['mesin'], $this->keahlianDari($mekanik));
        $this->assertTrue($mekanik->fresh()->aktif);
    }

    public function test_form_lama_berisi_spesialis_diminta_muat_ulang(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/mekanik', ['nama' => 'Andi Wijaya', 'spesialis' => 'mesin', 'no_hp' => '081255500011'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Halaman ini versi lama. Muat ulang halaman lalu simpan lagi.');

        $this->assertSame(0, Mekanik::count());
    }

    public function test_hapus_mekanik_menyimpan_keahlian_tapi_keluar_dari_kosakata(): void
    {
        $andi = Mekanik::buat(['nama' => 'Andi Wijaya', 'aktif' => true], ['mesin', 'ac mobil']);
        Mekanik::buat(['nama' => 'Joko Susilo', 'aktif' => true], 'mesin');

        $this->actingAs($this->admin)->deleteJson("/admin/mekanik/{$andi->id_mekanik}")->assertOk();

        $this->assertSame(['mesin', 'ac mobil'], Mekanik::withTrashed()->find($andi->id_mekanik)->keahlian->pluck('keahlian')->all());
        $this->actingAs($this->admin)
            ->get('/admin/mekanik')
            ->assertOk()
            ->assertViewHas('kosakataKeahlian', fn ($kosakata): bool => $kosakata->all() === ['mesin']);
    }

    public function test_cari_dan_filter_menemukan_keahlian_kedua(): void
    {
        Mekanik::buat(['nama' => 'Andi Wijaya', 'aktif' => true], ['mesin', 'kelistrikan']);
        Mekanik::buat(['nama' => 'Hendra Gunawan', 'aktif' => true], 'kaki-kaki');

        $nama = fn (string $url): array => $this->actingAs($this->admin)->get($url)->assertOk()
            ->viewData('mekanik')->pluck('nama')->all();

        $this->assertSame(['Andi Wijaya'], $nama('/admin/mekanik?q=listrik'));
        $this->assertSame(['Andi Wijaya'], $nama('/admin/mekanik?keahlian=kelistrikan'));
        $this->assertSame([], $nama('/admin/mekanik?keahlian=tidak-ada'));
    }

    public function test_pemilik_tidak_bisa_mengubah_keahlian(): void
    {
        $mekanik = Mekanik::buat(['nama' => 'Andi Wijaya', 'aktif' => true], 'mesin');
        $pemilik = User::factory()->pemilik()->create();

        $this->actingAs($pemilik)
            ->putJson("/admin/mekanik/{$mekanik->id_mekanik}", ['nama' => 'Andi Wijaya', 'keahlian' => ['kelistrikan'], 'no_hp' => '081255500011', 'aktif' => true])
            ->assertForbidden();

        $this->assertSame(['mesin'], $this->keahlianDari($mekanik));
    }

    /**
     * Tanda "Cocok" di modal terima membandingkan keahlian mekanik dengan kategori
     * layanan pesanan. Perawatan rutin bisa dikerjakan siapa saja, jadi tidak dihitung.
     */
    public function test_kategori_keahlian_pesanan_mengabaikan_perawatan_rutin(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_MENUNGGU);
        $this->assertSame([], $pesanan->kategoriKeahlian());

        foreach ([['Servis Kelistrikan', 'Kelistrikan'], ['Tune Up Mesin', 'mesin'], ['Ganti Kampas Kopling', 'mesin'], ['Ganti Filter Udara', 'perawatan rutin']] as [$nama, $kategori]) {
            $layanan = JenisLayanan::create(['nama_layanan' => $nama, 'kategori' => $kategori, 'harga_jasa' => 100000, 'estimasi_menit' => 60, 'aktif' => true]);
            $pesanan->detailLayanan()->create(['id_layanan' => $layanan->id_layanan, 'jumlah' => 1, 'harga_jasa' => 100000, 'subtotal' => 100000]);
        }

        $this->assertSame(['kelistrikan', 'mesin'], $pesanan->fresh()->kategoriKeahlian());
    }
}
