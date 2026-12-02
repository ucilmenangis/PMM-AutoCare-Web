<?php

namespace Tests\Feature;

use App\Models\DetailLayanan;
use App\Models\DetailSparepart;
use App\Models\JenisLayanan;
use App\Models\Mobil;
use App\Models\Notifikasi;
use App\Models\Pesanan;
use App\Models\User;
use App\Services\PesananService;
use App\Support\WaktuBisnis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Jasa yang ditambah saat pesanan dikerjakan menunggu persetujuan pelanggan,
 * sama seperti sparepart tambahan.
 */
class PersetujuanJasaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $pelanggan;

    private Pesanan $pesanan;

    private JenisLayanan $rem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->pelanggan = User::factory()->pelanggan()->create();
        $idPelanggan = $this->pelanggan->pelanggan->id_pelanggan;

        $mobil = Mobil::create([
            'id_pelanggan' => $idPelanggan, 'plat_nomor' => 'N 1234 AB', 'merk' => 'Toyota', 'tipe' => 'Avanza', 'tahun' => 2018,
        ]);

        $this->pesanan = Pesanan::create([
            'kode_pesanan' => 'PMM-20261101-001',
            'id_pelanggan' => $idPelanggan,
            'id_mobil' => $mobil->id_mobil,
            'keluhan' => 'Mesin bergetar saat idling.',
            'status' => Pesanan::STATUS_DIKERJAKAN,
            'total_biaya' => 150000,
            'waktu_pesan' => now()->subHour(),
        ]);

        $oli = JenisLayanan::create(['nama_layanan' => 'Ganti Oli Mesin', 'kategori' => 'perawatan rutin', 'harga_jasa' => 150000, 'estimasi_menit' => 45]);
        $this->pesanan->detailLayanan()->create([
            'id_layanan' => $oli->id_layanan, 'jumlah' => 1, 'harga_jasa' => 150000, 'subtotal' => 150000,
        ]);

        $this->rem = JenisLayanan::create(['nama_layanan' => 'Servis Rem', 'kategori' => 'kaki-kaki', 'harga_jasa' => 120000, 'estimasi_menit' => 60]);
    }

    private function tambah(?string $alasan = 'Kampas rem tinggal 2 mm, batas aman 3 mm.', ?JenisLayanan $layanan = null, ?User $sebagai = null): TestResponse
    {
        return $this->actingAs($sebagai ?? $this->admin)->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/layanan", [
            'id_layanan' => ($layanan ?? $this->rem)->id_layanan,
            'alasan' => $alasan,
        ]);
    }

    private function putuskan(DetailLayanan $detail, string $aksi, ?User $sebagai = null, ?string $alasan = null): TestResponse
    {
        return $this->actingAs($sebagai ?? $this->pelanggan)
            ->postJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}/layanan/{$detail->id_detail}/{$aksi}", array_filter(['alasan' => $alasan]));
    }

    private function tambahan(): DetailLayanan
    {
        return DetailLayanan::where('id_layanan', $this->rem->id_layanan)->firstOrFail();
    }

    public function test_jasa_tambahan_menunggu_persetujuan_dan_belum_masuk_tagihan(): void
    {
        $this->tambah()->assertOk();

        $detail = $this->tambahan();
        $this->assertSame(DetailSparepart::PERSETUJUAN_MENUNGGU, $detail->status_persetujuan);
        $this->assertSame('Kampas rem tinggal 2 mm, batas aman 3 mm.', $detail->alasan);
        $this->assertNull($detail->batas_jawab_at);
        $this->assertEquals(150000, $this->pesanan->fresh()->total_biaya);
        $this->assertSame(1, Notifikasi::where('jenis', Notifikasi::JENIS_PERSETUJUAN_JASA)->count());
    }

    public function test_alasan_wajib_dan_tanpa_simbol(): void
    {
        $this->tambah(null)->assertStatus(422)->assertJsonValidationErrors('alasan');
        $this->tambah('<script>alert(1)</script> rem')->assertStatus(422)->assertJsonValidationErrors('alasan');
        $this->assertSame(1, $this->pesanan->detailLayanan()->count());
    }

    public function test_jasa_saat_diterima_menjadi_estimasi_awal_dengan_batas_sehari(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DITERIMA]);
        $this->actingAs($this->admin)->patchJson(route('admin.pesanan.datang', $this->pesanan))->assertOk();

        $this->tambah()->assertOk();
        $this->assertNotNull($this->pesanan->fresh()->datang_at);
        $this->assertSame(1, $this->pesanan->riwayatStatus()->where('jenis_peristiwa', 'mobil_datang')->count());

        $detail = $this->tambahan();
        $this->assertSame(DetailSparepart::PERSETUJUAN_MENUNGGU, $detail->status_persetujuan);
        $this->assertSame(DetailSparepart::JENIS_ESTIMASI, $detail->jenis_persetujuan);
        $this->assertTrue($detail->batas_jawab_at->between(now()->addMinutes(1439), now()->addMinutes(1441)));
        $this->assertSame(1, Notifikasi::where('judul', 'Persetujuan Estimasi Jasa')->count());
    }

    public function test_jasa_tidak_dapat_dicatat_sebelum_diterima(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_MENUNGGU]);

        $this->tambah()->assertStatus(422);
    }

    /** Selesai bila F1: Budi menolak satu estimasi, menyetujui yang lain, tagihan hanya yang disetujui. */
    public function test_estimasi_ditolak_sebagian_lalu_tagihan_hanya_yang_disetujui(): void
    {
        $this->jadikanEstimasiKosong();
        $tuneUp = JenisLayanan::create(['nama_layanan' => 'Tune Up Mesin', 'kategori' => 'mesin', 'harga_jasa' => 350000, 'estimasi_menit' => 120]);
        $this->tambah()->assertOk();
        $this->tambah('Mesin pincang saat idle, perlu tune up.', $tuneUp)->assertOk();
        $rem = $this->tambahan();
        $barisTuneUp = DetailLayanan::where('id_layanan', $tuneUp->id_layanan)->firstOrFail();

        $this->putuskan($rem, 'tolak', alasan: 'Ganti di servis berikutnya saja')->assertOk();
        $this->putuskan($barisTuneUp, 'setujui')->assertOk();

        $this->assertSame('Ganti di servis berikutnya saja', $rem->fresh()->alasan_pelanggan);
        $this->assertSame(Pesanan::STATUS_DITERIMA, $this->pesanan->fresh()->status);
        $this->actingAs($this->admin)->patchJson(route('admin.pesanan.kerjakan', $this->pesanan))->assertOk();
        $this->assertEquals(350000, $this->pesanan->fresh()->total_biaya);
    }

    public function test_semua_estimasi_ditolak_membatalkan_pesanan_tanpa_biaya(): void
    {
        $this->jadikanEstimasiKosong();
        $this->tambah()->assertOk();

        $this->putuskan($this->tambahan(), 'tolak')->assertOk();

        $pesanan = $this->pesanan->fresh();
        $this->assertSame(Pesanan::STATUS_DIBATALKAN, $pesanan->status);
        $this->assertSame(PesananService::ALASAN_ESTIMASI_DITOLAK, $pesanan->alasan_tolak);
        $this->assertEquals(0, $pesanan->total_biaya);
    }

    /** Selesai bila F1: Siti tidak menjawab sehari, diingatkan sekali, lalu pesanan dibatalkan sistem. */
    public function test_estimasi_tidak_dijawab_sehari_diingatkan_lalu_dibatalkan(): void
    {
        $this->jadikanEstimasiKosong();
        $this->tambah()->assertOk();
        $batas = WaktuBisnis::tampil($this->tambahan()->batas_jawab_at)->format('H:i');

        $this->travel(1261)->minutes();
        $this->artisan('persetujuan:kedaluwarsa')->assertSuccessful();
        $this->assertSame(1, Notifikasi::where('judul', 'Pengingat Persetujuan Estimasi Jasa')->count());
        $this->assertSame(Pesanan::STATUS_DITERIMA, $this->pesanan->fresh()->status);

        $this->travel(180)->minutes();
        $this->artisan('persetujuan:kedaluwarsa')->assertSuccessful();

        $keterangan = "Estimasi tidak dijawab sampai {$batas} WIB, dibatalkan sistem. Mobil Anda bisa diambil di bengkel.";
        $this->assertSame(Pesanan::STATUS_DIBATALKAN, $this->pesanan->fresh()->status);
        $this->assertSame($keterangan, $this->pesanan->riwayatStatus()->where('status', Pesanan::STATUS_DIBATALKAN)->value('keterangan'));
    }

    /** Pesanan diterima tanpa item disetujui, sehingga semua yang dicatat admin adalah estimasi awal. */
    private function jadikanEstimasiKosong(): void
    {
        $this->pesanan->detailLayanan()->delete();
        $this->pesanan->update(['status' => Pesanan::STATUS_DITERIMA, 'total_biaya' => 0, 'datang_at' => now()]);
    }

    public function test_layanan_yang_sudah_ada_atau_nonaktif_ditolak(): void
    {
        $this->tambah(layanan: JenisLayanan::where('nama_layanan', 'Ganti Oli Mesin')->first())
            ->assertStatus(422)->assertJsonValidationErrors('id_layanan');

        $this->rem->update(['aktif' => false]);
        $this->tambah()->assertStatus(422)->assertJsonValidationErrors('id_layanan');
    }

    public function test_pemilik_tidak_dapat_menambah_jasa(): void
    {
        $this->tambah(sebagai: User::factory()->pemilik()->create())->assertForbidden();
    }

    public function test_pelanggan_menyetujui_jasa_lalu_total_bertambah(): void
    {
        $this->tambah()->assertOk();

        $this->putuskan($this->tambahan(), 'setujui')
            ->assertOk()
            ->assertJsonPath('data.status_persetujuan', DetailSparepart::PERSETUJUAN_DISETUJUI);

        $this->assertEquals(270000, $this->pesanan->fresh()->total_biaya);
    }

    public function test_pelanggan_menolak_jasa_lalu_total_tetap(): void
    {
        $this->tambah()->assertOk();

        $this->putuskan($this->tambahan(), 'tolak')->assertOk();

        $this->assertSame(DetailSparepart::PERSETUJUAN_DITOLAK, $this->tambahan()->status_persetujuan);
        $this->assertEquals(150000, $this->pesanan->fresh()->total_biaya);
    }

    public function test_keputusan_kedua_dan_pelanggan_lain_ditolak(): void
    {
        $this->tambah()->assertOk();
        $this->putuskan($this->tambahan(), 'setujui')->assertOk();

        $this->putuskan($this->tambahan(), 'tolak')
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'PERSETUJUAN_SUDAH_DIPUTUSKAN');

        $this->putuskan($this->tambahan(), 'setujui', User::factory()->pelanggan()->create())->assertForbidden();
    }

    public function test_jasa_tambahan_tanpa_batas_tetap_menunggu_lalu_masih_bisa_dijawab(): void
    {
        $this->tambah()->assertOk();
        $this->assertNull($this->tambahan()->batas_jawab_at);

        $this->travel(61)->minutes();
        $this->artisan('persetujuan:kedaluwarsa')->assertSuccessful();
        $this->assertNotNull($this->tambahan()->diingatkan_at);

        $this->travel(2)->days();
        $this->artisan('persetujuan:kedaluwarsa')->assertSuccessful();
        $this->assertSame(DetailSparepart::PERSETUJUAN_MENUNGGU, $this->tambahan()->status_persetujuan);
        $this->assertFalse($this->tambahan()->ditolak_otomatis);

        $this->putuskan($this->tambahan(), 'setujui')->assertOk();
        $this->assertEquals(270000, $this->pesanan->fresh()->total_biaya);
    }

    public function test_admin_mencatat_jawaban_jasa_lewat_telepon(): void
    {
        $this->tambah()->assertOk();

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/layanan/{$this->tambahan()->id_detail}/jawaban", [
                'setuju' => false,
                'alasan' => 'Pelanggan menolak lewat telepon, ganti bulan depan.',
            ])->assertOk();

        $detail = $this->tambahan();
        $this->assertSame(DetailSparepart::PERSETUJUAN_DITOLAK, $detail->status_persetujuan);
        $this->assertTrue($detail->dicatat_admin);
        $this->assertEquals(150000, $this->pesanan->fresh()->total_biaya);
    }

    public function test_pesanan_tidak_dapat_selesai_selama_ada_jasa_menunggu(): void
    {
        $this->tambah()->assertOk();

        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.selesai', $this->pesanan))
            ->assertStatus(422);

        $this->assertSame(Pesanan::STATUS_DIKERJAKAN, $this->pesanan->fresh()->status);
    }

    public function test_admin_dapat_membatalkan_jasa_tambahan(): void
    {
        $this->tambah()->assertOk();
        $this->putuskan($this->tambahan(), 'setujui')->assertOk();

        $this->actingAs($this->admin)
            ->deleteJson("/admin/pesanan/{$this->pesanan->id_pesanan}/layanan/{$this->tambahan()->id_detail}")
            ->assertOk();

        $this->assertSame(1, $this->pesanan->detailLayanan()->count());
        $this->assertEquals(150000, $this->pesanan->fresh()->total_biaya);
    }

    public function test_jasa_awal_tidak_dapat_dibatalkan_lewat_jalur_tambahan(): void
    {
        $awal = $this->pesanan->detailLayanan()->firstOrFail();

        $this->actingAs($this->admin)
            ->deleteJson("/admin/pesanan/{$this->pesanan->id_pesanan}/layanan/{$awal->id_detail}")
            ->assertStatus(422);
    }

    public function test_api_detail_dan_nota_membawa_status_jasa(): void
    {
        $this->tambah()->assertOk();

        $this->actingAs($this->pelanggan)->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}")
            ->assertOk()
            ->assertJsonPath('data.detail_layanan.1.id_detail', $this->tambahan()->id_detail)
            ->assertJsonPath('data.detail_layanan.1.status_persetujuan', DetailSparepart::PERSETUJUAN_MENUNGGU)
            ->assertJsonPath('data.detail_layanan.1.alasan', 'Kampas rem tinggal 2 mm, batas aman 3 mm.');

        $this->putuskan($this->tambahan(), 'tolak')->assertOk();
        $this->pesanan->update(['status' => Pesanan::STATUS_SELESAI]);

        $this->actingAs($this->pelanggan)->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}/nota")
            ->assertOk()
            ->assertJsonCount(1, 'data.detail_layanan')
            ->assertJsonPath('data.subtotal_jasa', 150000);
    }
}
