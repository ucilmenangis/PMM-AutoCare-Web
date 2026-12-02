<?php

namespace Tests\Feature\Admin;

use App\Models\DetailSparepart;
use App\Models\JenisLayanan;
use App\Models\MetodeBayar;
use App\Models\Mobil;
use App\Models\Pemasok;
use App\Models\Pembayaran;
use App\Models\Pembelian;
use App\Models\Pesanan;
use App\Models\Sparepart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Panel Perlu Tindakan menampilkan pesanan yang diam menunggu admin, supaya
 * tidak ada keadaan yang macet tanpa ada yang diingatkan.
 */
class DashboardPerluTindakanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $idPelanggan;

    private int $idMobil;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $pelanggan = User::factory()->pelanggan()->create();
        $this->idPelanggan = $pelanggan->pelanggan->id_pelanggan;
        $this->idMobil = Mobil::create([
            'id_pelanggan' => $this->idPelanggan, 'plat_nomor' => 'N 1234 AB', 'merk' => 'Toyota', 'tipe' => 'Avanza', 'tahun' => 2018,
        ])->id_mobil;
    }

    public function test_tambahan_belum_dijawab_lebih_dari_satu_jam_muncul(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_DIKERJAKAN);
        $layanan = JenisLayanan::create(['nama_layanan' => 'Servis Rem', 'harga_jasa' => 120000, 'estimasi_menit' => 60]);
        $pesanan->detailLayanan()->create([
            'id_layanan' => $layanan->id_layanan, 'jumlah' => 1, 'harga_jasa' => 120000, 'subtotal' => 120000,
            'status_persetujuan' => DetailSparepart::PERSETUJUAN_MENUNGGU, 'jenis_persetujuan' => DetailSparepart::JENIS_TAMBAHAN,
        ]);

        $this->assertSame(0, $this->jumlah('tambahan'));
        $this->travel(61)->minutes();
        $this->assertSame(1, $this->jumlah('tambahan'));
    }

    public function test_mobil_datang_tanpa_estimasi_lebih_dari_satu_jam_muncul(): void
    {
        $kosong = $this->pesanan(Pesanan::STATUS_DITERIMA);
        $kosong->forceFill(['datang_at' => now()])->save();
        $sudahEstimasi = $this->pesanan(Pesanan::STATUS_DITERIMA);
        $sudahEstimasi->forceFill(['datang_at' => now()])->save();
        $layanan = JenisLayanan::create(['nama_layanan' => 'Tune Up', 'harga_jasa' => 350000, 'estimasi_menit' => 120]);
        $sudahEstimasi->detailLayanan()->create([
            'id_layanan' => $layanan->id_layanan, 'jumlah' => 1, 'harga_jasa' => 350000, 'subtotal' => 350000,
        ]);

        $this->assertSame(0, $this->jumlah('belum-diperiksa'));
        $this->travel(61)->minutes();
        $this->assertSame(1, $this->jumlah('belum-diperiksa'));
    }

    public function test_selesai_belum_dibayar_muncul_dan_hilang_setelah_lunas(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_SELESAI);
        $this->assertSame(1, $this->jumlah('belum-dibayar'));

        $tunai = MetodeBayar::create(['nama_metode' => 'Tunai di Bengkel', 'jenis' => 'tunai', 'aktif' => true]);
        Pembayaran::create([
            'id_pesanan' => $pesanan->id_pesanan, 'id_metode' => $tunai->id_metode, 'jumlah' => 150000,
            'status_bayar' => Pembayaran::STATUS_LUNAS, 'waktu_bayar' => now(), 'diverifikasi_oleh' => $this->admin->id_user,
        ]);
        $this->assertSame(0, $this->jumlah('belum-dibayar'));
    }

    public function test_stok_kritis_muncul_di_panel(): void
    {
        Sparepart::create(['nama' => 'Kabel Busi', 'satuan' => 'set', 'harga' => 120000, 'harga_beli' => 80000, 'stok' => 0, 'stok_minimal' => 3]);
        Sparepart::create(['nama' => 'Oli Mesin', 'satuan' => 'liter', 'harga' => 85000, 'harga_beli' => 60000, 'stok' => 10, 'stok_minimal' => 5]);

        $this->assertSame(1, $this->jumlah('stok-kritis'));
    }

    public function test_utang_pembelian_jatuh_tempo_hilang_setelah_lunas(): void
    {
        $pemasok = Pemasok::create(['nama' => 'Toko Uji', 'aktif' => true]);
        $pembelian = Pembelian::create([
            'kode_pembelian' => 'PBL-20261128-001',
            'id_pemasok' => $pemasok->id_pemasok,
            'tanggal' => now()->subDays(5)->toDateString(),
            'status_bayar' => Pembelian::STATUS_UTANG,
            'jatuh_tempo' => now()->subDay()->toDateString(),
            'total' => 100000,
            'dicatat_oleh' => $this->admin->id_user,
        ]);

        $this->assertSame(1, $this->jumlah('utang-pembelian'));

        $pembelian->update(['dibayar_at' => now()]);

        $this->assertSame(0, $this->jumlah('utang-pembelian'));
    }

    private function jumlah(string $kunci): int
    {
        $baris = collect($this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->viewData('perluTindakan'))
            ->firstWhere('kunci', $kunci);

        return $baris['jumlah'] ?? 0;
    }

    private function pesanan(string $status): Pesanan
    {
        $this->urut++;

        return Pesanan::create([
            'kode_pesanan' => 'PMM-20261128-'.str_pad((string) $this->urut, 3, '0', STR_PAD_LEFT),
            'id_pelanggan' => $this->idPelanggan,
            'id_mobil' => $this->idMobil,
            'keluhan' => 'Mesin bergetar saat idling.',
            'status' => $status,
            'total_biaya' => 150000,
            'waktu_pesan' => now(),
        ]);
    }
}
