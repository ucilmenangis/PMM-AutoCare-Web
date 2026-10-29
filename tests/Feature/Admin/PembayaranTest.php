<?php

namespace Tests\Feature\Admin;

use App\Models\MetodeBayar;
use App\Models\Mobil;
use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Admin mencatat pembayaran lunas untuk pesanan yang sudah selesai.
 */
class PembayaranTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $pelanggan;

    private Pesanan $pesanan;

    private MetodeBayar $tunai;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->pelanggan = User::factory()->pelanggan()->create();
        $idPelanggan = $this->pelanggan->pelanggan->id_pelanggan;

        $mobil = Mobil::create([
            'id_pelanggan' => $idPelanggan,
            'plat_nomor' => 'N 1234 AB',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2018,
        ]);

        $this->pesanan = Pesanan::create([
            'kode_pesanan' => 'PMM-20261101-001',
            'id_pelanggan' => $idPelanggan,
            'id_mobil' => $mobil->id_mobil,
            'keluhan' => 'Mesin bergetar saat idling.',
            'status' => Pesanan::STATUS_SELESAI,
            'total_biaya' => 370000,
            'waktu_pesan' => now()->subDay(),
        ]);

        $this->tunai = MetodeBayar::create(['nama_metode' => 'Tunai di Bengkel', 'jenis' => 'tunai', 'aktif' => true]);
    }

    private function catat(array $data = [], ?User $sebagai = null): TestResponse
    {
        return $this->actingAs($sebagai ?? $this->admin)
            ->postJson(route('admin.pesanan.pembayaran.store', $this->pesanan), [
                'id_metode' => $this->tunai->id_metode,
                ...$data,
            ]);
    }

    public function test_admin_mencatat_pembayaran_lunas_sebesar_total_biaya(): void
    {
        $this->catat(['catatan' => 'Dibayar saat ambil mobil'])->assertOk();

        $pembayaran = $this->pesanan->pembayaran()->firstOrFail();
        $this->assertSame(Pembayaran::STATUS_LUNAS, $pembayaran->status_bayar);
        $this->assertEquals(370000, $pembayaran->jumlah);
        $this->assertSame($this->tunai->id_metode, $pembayaran->id_metode);
        $this->assertSame($this->admin->id_user, $pembayaran->diverifikasi_oleh);
        $this->assertNotNull($pembayaran->waktu_bayar);
        $this->assertDatabaseHas('tb_notifikasi', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'jenis' => Notifikasi::JENIS_PEMBAYARAN_LUNAS,
        ]);
    }

    public function test_pesanan_yang_belum_selesai_tidak_dapat_dibayar(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);

        $this->catat()->assertStatus(422);

        $this->assertDatabaseCount('tb_pembayaran', 0);
    }

    public function test_pesanan_yang_sudah_lunas_tidak_dicatat_dua_kali(): void
    {
        $this->catat()->assertOk();

        $this->catat()->assertStatus(422);

        $this->assertDatabaseCount('tb_pembayaran', 1);
    }

    public function test_metode_nonaktif_ditolak(): void
    {
        $this->tunai->update(['aktif' => false]);

        $this->catat()->assertStatus(422)->assertJsonValidationErrors('id_metode');
    }

    public function test_pemilik_tidak_dapat_mencatat_pembayaran(): void
    {
        $this->catat([], User::factory()->pemilik()->create())->assertForbidden();

        $this->assertDatabaseCount('tb_pembayaran', 0);
    }

    public function test_nota_dan_detail_api_menampilkan_status_bayar(): void
    {
        $this->actingAs($this->pelanggan)
            ->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}/nota")
            ->assertOk()
            ->assertJsonPath('data.pembayaran', null);

        $this->catat()->assertOk();

        $this->actingAs($this->pelanggan)
            ->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}/nota")
            ->assertOk()
            ->assertJsonPath('data.pembayaran.status_bayar', Pembayaran::STATUS_LUNAS)
            ->assertJsonPath('data.pembayaran.metode', 'Tunai di Bengkel')
            ->assertJsonPath('data.pembayaran.jumlah', 370000);

        $this->actingAs($this->pelanggan)
            ->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}")
            ->assertOk()
            ->assertJsonPath('data.pembayaran.status_bayar', Pembayaran::STATUS_LUNAS)
            ->assertJsonStructure(['data' => ['pembayaran' => ['waktu_bayar']]]);
    }
}
