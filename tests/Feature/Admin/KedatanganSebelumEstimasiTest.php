<?php

namespace Tests\Feature\Admin;

use App\Models\JenisLayanan;
use App\Models\Pesanan;
use App\Models\Sparepart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bengkel baru memeriksa, mencatat estimasi, dan mengerjakan mobil setelah
 * kedatangannya dicatat admin lewat tombol Mobil Datang.
 */
class KedatanganSebelumEstimasiTest extends TestCase
{
    use RefreshDatabase;

    public function test_estimasi_jasa_ditolak_sebelum_mobil_datang(): void
    {
        $pesanan = $this->pesananDiterima();
        $layanan = $this->layanan();

        $this->actingAs($this->admin())
            ->postJson(route('admin.pesanan.layanan.store', $pesanan), $this->dataJasa($layanan))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Catat kedatangan mobil dulu sebelum mencatat estimasi.');

        $this->assertSame(0, $pesanan->detailLayanan()->count());
    }

    public function test_estimasi_jasa_diterima_setelah_mobil_datang(): void
    {
        $pesanan = $this->pesananDiterima(datang: true);

        $this->actingAs($this->admin())
            ->postJson(route('admin.pesanan.layanan.store', $pesanan), $this->dataJasa($this->layanan()))
            ->assertOk();

        $this->assertSame(1, $pesanan->detailLayanan()->count());
    }

    public function test_estimasi_sparepart_ditolak_sebelum_mobil_datang(): void
    {
        $pesanan = $this->pesananDiterima();
        $sparepart = Sparepart::create([
            'nama' => 'Filter Oli', 'satuan' => 'pcs', 'harga' => 45000, 'stok' => 10, 'stok_minimal' => 2,
        ]);

        $this->actingAs($this->admin())
            ->postJson(route('admin.pesanan.sparepart.store', $pesanan), [
                'id_sparepart' => $sparepart->id_sparepart,
                'jumlah' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Catat kedatangan mobil dulu sebelum mencatat estimasi.');

        $this->assertSame(0, $pesanan->detailSparepart()->count());
        $this->assertSame(10, $sparepart->fresh()->stok);
    }

    public function test_mulai_kerjakan_ditolak_sebelum_mobil_datang(): void
    {
        $pesanan = $this->pesananDiterima();

        $this->actingAs($this->admin())
            ->patchJson(route('admin.pesanan.kerjakan', $pesanan))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Catat kedatangan mobil dulu sebelum mulai mengerjakan.');

        $pesanan->refresh();
        $this->assertSame(Pesanan::STATUS_DITERIMA, $pesanan->status);
        $this->assertNull($pesanan->datang_at);
    }

    public function test_halaman_detail_mengunci_form_estimasi_sebelum_mobil_datang(): void
    {
        $pesanan = $this->pesananDiterima();
        $this->layanan();

        $this->actingAs($this->admin())
            ->get(route('admin.pesanan.show', $pesanan))
            ->assertOk()
            ->assertSee('Catat kedatangan mobil dulu.')
            ->assertSee('Mobil Datang');
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function pesananDiterima(bool $datang = false): Pesanan
    {
        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = $pelanggan->mobil()->create([
            'plat_nomor' => 'N 1234 AB', 'merk' => 'Toyota', 'tipe' => 'Avanza', 'tahun' => 2018,
        ]);

        return Pesanan::create([
            'kode_pesanan' => 'PMM-20261203-001',
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'keluhan' => 'Mesin bergetar saat idle',
            'status' => Pesanan::STATUS_DITERIMA,
            'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0,
            'waktu_pesan' => now(),
            'datang_at' => $datang ? now() : null,
        ]);
    }

    private function layanan(): JenisLayanan
    {
        return JenisLayanan::create([
            'nama_layanan' => 'Tune Up Mesin',
            'kategori' => 'Mesin',
            'harga_jasa' => 350000,
            'estimasi_menit' => 90,
            'aktif' => true,
        ]);
    }

    /**
     * @return array{id_layanan: int, alasan: string}
     */
    private function dataJasa(JenisLayanan $layanan): array
    {
        return ['id_layanan' => $layanan->id_layanan, 'alasan' => 'Mesin bergetar karena pembakaran tidak rata.'];
    }
}
