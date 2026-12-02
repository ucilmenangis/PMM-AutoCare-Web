<?php

namespace Tests\Feature;

use App\Models\DetailSparepart;
use App\Models\JenisLayanan;
use App\Models\Mobil;
use App\Models\Notifikasi;
use App\Models\Pesanan;
use App\Models\Sparepart;
use App\Models\User;
use App\Services\PersetujuanTambahanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Sparepart yang ditambah saat pesanan dikerjakan menunggu persetujuan pelanggan.
 */
class PersetujuanSparepartTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $pelanggan;

    private Pesanan $pesanan;

    private Sparepart $oli;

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
            'status' => Pesanan::STATUS_DIKERJAKAN,
            'total_biaya' => 150000,
            'waktu_pesan' => now()->subHour(),
        ]);

        $layanan = JenisLayanan::create(['nama_layanan' => 'Ganti Oli Mesin', 'harga_jasa' => 150000, 'estimasi_menit' => 45]);
        $this->pesanan->detailLayanan()->create([
            'id_layanan' => $layanan->id_layanan, 'jumlah' => 1, 'harga_jasa' => 150000, 'subtotal' => 150000,
        ]);

        $this->oli = Sparepart::create([
            'nama' => 'Oli Mesin 5W-30', 'satuan' => 'liter', 'harga' => 85000, 'stok' => 10, 'stok_minimal' => 2,
        ]);
    }

    private function catat(int $jumlah = 2, ?string $alasan = 'Oli sudah hitam dan di bawah batas minimum.'): TestResponse
    {
        return $this->actingAs($this->admin)->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/sparepart", [
            'id_sparepart' => $this->oli->id_sparepart,
            'jumlah' => $jumlah,
            'alasan' => $alasan,
        ]);
    }

    private function putuskan(DetailSparepart $detail, string $aksi, ?User $sebagai = null): TestResponse
    {
        return $this->actingAs($sebagai ?? $this->pelanggan)
            ->postJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}/sparepart/{$detail->id_detail}/{$aksi}");
    }

    private function detail(): DetailSparepart
    {
        return DetailSparepart::firstOrFail();
    }

    public function test_sparepart_saat_diterima_menjadi_estimasi_tanpa_mengubah_stok_dan_total(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DITERIMA]);
        $this->actingAs($this->admin)->patchJson(route('admin.pesanan.datang', $this->pesanan))->assertOk();

        $this->catat()->assertOk();
        $this->assertNotNull($this->pesanan->fresh()->datang_at);
        $this->assertSame(1, $this->pesanan->riwayatStatus()->where('jenis_peristiwa', 'mobil_datang')->count());

        $this->assertSame(DetailSparepart::PERSETUJUAN_MENUNGGU, $this->detail()->status_persetujuan);
        $this->assertSame(DetailSparepart::JENIS_ESTIMASI, $this->detail()->jenis_persetujuan);
        $this->assertSame(10, $this->oli->fresh()->stok);
        $this->assertEquals(150000, $this->pesanan->fresh()->total_biaya);
    }

    public function test_sparepart_saat_dikerjakan_menunggu_persetujuan_tanpa_mengubah_stok_dan_total(): void
    {
        $this->catat()->assertOk()->assertJsonPath('message', fn (string $pesan) => str_contains($pesan, 'persetujuan'));

        $this->assertSame(DetailSparepart::PERSETUJUAN_MENUNGGU, $this->detail()->status_persetujuan);
        $this->assertSame(10, $this->oli->fresh()->stok);
        $this->assertEquals(150000, $this->pesanan->fresh()->total_biaya);
        $this->assertDatabaseHas('tb_notifikasi', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'jenis' => Notifikasi::JENIS_PERSETUJUAN_SPAREPART,
        ]);
    }

    public function test_pelanggan_menyetujui_sparepart_tambahan(): void
    {
        $this->catat();

        $this->putuskan($this->detail(), 'setujui')
            ->assertOk()
            ->assertJsonPath('data.status_persetujuan', DetailSparepart::PERSETUJUAN_DISETUJUI);

        $this->assertNotNull($this->detail()->diputuskan_at);
        $this->assertSame(8, $this->oli->fresh()->stok);
        $this->assertEquals(320000, $this->pesanan->fresh()->total_biaya);
    }

    public function test_pelanggan_menolak_sparepart_tambahan(): void
    {
        $this->catat();

        $this->putuskan($this->detail(), 'tolak')
            ->assertOk()
            ->assertJsonPath('data.status_persetujuan', DetailSparepart::PERSETUJUAN_DITOLAK);

        $this->assertSame(10, $this->oli->fresh()->stok);
        $this->assertEquals(150000, $this->pesanan->fresh()->total_biaya);
    }

    public function test_persetujuan_ditolak_bila_stok_sudah_habis(): void
    {
        $this->catat(5);
        $this->oli->update(['stok' => 3]);

        $this->putuskan($this->detail(), 'setujui')
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'STOK_TIDAK_CUKUP');

        $this->assertTrue($this->detail()->menungguPersetujuan());
        $this->assertSame(3, $this->oli->fresh()->stok);
    }

    public function test_keputusan_tidak_dapat_diubah(): void
    {
        $this->catat();
        $this->putuskan($this->detail(), 'tolak')->assertOk();

        $this->putuskan($this->detail(), 'setujui')
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'PERSETUJUAN_SUDAH_DIPUTUSKAN');

        $this->assertSame(10, $this->oli->fresh()->stok);
    }

    public function test_pelanggan_lain_tidak_dapat_memutuskan(): void
    {
        $this->catat();

        $this->putuskan($this->detail(), 'setujui', User::factory()->pelanggan()->create())->assertStatus(403);

        $this->assertTrue($this->detail()->menungguPersetujuan());
    }

    public function test_pesanan_tidak_dapat_selesai_selama_ada_sparepart_menunggu(): void
    {
        $this->catat();

        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.selesai', $this->pesanan))
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $pesan) => str_contains($pesan, 'persetujuan'));

        $this->putuskan($this->detail(), 'tolak');

        $this->actingAs($this->admin)->patchJson(route('admin.pesanan.selesai', $this->pesanan), $this->tesAkhir())->assertOk();
    }

    public function test_batal_catat_sparepart_menunggu_tidak_menambah_stok(): void
    {
        $this->catat();

        $this->actingAs($this->admin)
            ->deleteJson(route('admin.pesanan.sparepart.destroy', [$this->pesanan, $this->detail()->id_detail]))
            ->assertOk();

        $this->assertSame(10, $this->oli->fresh()->stok);
        $this->assertDatabaseCount('tb_detail_sparepart', 0);
    }

    public function test_detail_pesanan_api_menampilkan_status_persetujuan_dan_alasan(): void
    {
        $this->catat();

        $this->actingAs($this->pelanggan)
            ->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}")
            ->assertOk()
            ->assertJsonPath('data.detail_sparepart.0.id_detail', $this->detail()->id_detail)
            ->assertJsonPath('data.detail_sparepart.0.status_persetujuan', DetailSparepart::PERSETUJUAN_MENUNGGU)
            ->assertJsonPath('data.detail_sparepart.0.alasan', 'Oli sudah hitam dan di bawah batas minimum.');
    }

    /** Pelanggan diminta setuju, jadi bengkel wajib menulis kenapa sparepart ini perlu. */
    public function test_sparepart_tambahan_saat_dikerjakan_wajib_punya_alasan(): void
    {
        $this->catat(alasan: null)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['alasan' => 'Tulis alasan sparepart tambahan ini, supaya pelanggan tahu kenapa perlu diganti.']);
        $this->catat(alasan: '<script>alert(1)</script>')->assertStatus(422)->assertJsonValidationErrors('alasan');

        $this->assertSame(0, DetailSparepart::count());
        $this->assertDatabaseMissing('tb_notifikasi', ['jenis' => Notifikasi::JENIS_PERSETUJUAN_SPAREPART]);
    }

    public function test_sparepart_sebelum_dikerjakan_tidak_wajib_alasan(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DITERIMA, 'datang_at' => now()]);

        $this->catat(alasan: null)->assertOk();

        $this->assertNull($this->detail()->alasan);
    }

    public function test_nota_hanya_berisi_sparepart_yang_disetujui(): void
    {
        $this->catat();
        $this->putuskan($this->detail(), 'tolak');
        $this->pesanan->update(['status' => Pesanan::STATUS_SELESAI]);

        $this->actingAs($this->pelanggan)
            ->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}/nota")
            ->assertOk()
            ->assertJsonCount(0, 'data.detail_sparepart')
            ->assertJsonPath('data.subtotal_sparepart', 0);
    }

    /** Tambahan saat dikerjakan tidak punya batas jawab; bengkel menahan item sampai pelanggan menjawab. */
    public function test_sparepart_tambahan_tidak_punya_batas_jawab(): void
    {
        $this->catat();

        $this->assertNull($this->detail()->batas_jawab_at);
        $this->actingAs($this->pelanggan)
            ->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}")
            ->assertJsonPath('data.detail_sparepart.0.batas_jawab_at', null);
    }

    public function test_pengingat_dikirim_sekali_setelah_satu_jam_tanpa_ancaman_ditolak(): void
    {
        $this->catat();

        $this->artisan('persetujuan:kedaluwarsa')->assertSuccessful();
        $this->assertSame(0, $this->jumlahNotifikasi('Pengingat Persetujuan Sparepart'));

        $this->travel(61)->minutes();
        $this->artisan('persetujuan:kedaluwarsa')->assertSuccessful();
        $this->artisan('persetujuan:kedaluwarsa')->assertSuccessful();

        $this->assertSame(1, $this->jumlahNotifikasi('Pengingat Persetujuan Sparepart'));
        $pesan = Notifikasi::where('judul', 'Pengingat Persetujuan Sparepart')->value('pesan');
        $this->assertStringNotContainsString('ditolak', $pesan);
        $this->assertTrue($this->detail()->menungguPersetujuan());
    }

    public function test_tidak_dijawab_berhari_hari_tetap_menunggu_lalu_masih_bisa_disetujui(): void
    {
        $this->catat();
        $this->travel(3)->days();

        $this->artisan('persetujuan:kedaluwarsa')->assertSuccessful();

        $this->assertTrue($this->detail()->menungguPersetujuan());
        $this->assertSame(0, $this->jumlahNotifikasi('Sparepart Tambahan Ditolak Otomatis'));

        $this->putuskan($this->detail(), 'setujui')->assertOk();
        $this->assertSame(8, $this->oli->fresh()->stok);
        $this->assertEquals(320000, $this->pesanan->fresh()->total_biaya);
    }

    public function test_admin_mencatat_persetujuan_pelanggan_lewat_telepon(): void
    {
        $this->catat();

        $this->catatJawaban(true)->assertOk();

        $detail = $this->detail();
        $this->assertSame(DetailSparepart::PERSETUJUAN_DISETUJUI, $detail->status_persetujuan);
        $this->assertTrue($detail->dicatat_admin);
        $this->assertSame(8, $this->oli->fresh()->stok);
        $this->assertEquals(320000, $this->pesanan->fresh()->total_biaya);
        $this->assertSame(1, $this->jumlahNotifikasi('Persetujuan Dicatat Bengkel'));
        $this->actingAs($this->pelanggan)
            ->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}")
            ->assertJsonPath('data.detail_sparepart.0.dicatat_admin', true);
    }

    public function test_admin_mencatat_penolakan_lewat_telepon_dengan_alasan(): void
    {
        $this->catat();

        $this->catatJawaban(false, '')->assertStatus(422)->assertJsonValidationErrors('alasan');
        $this->catatJawaban(false, 'Pelanggan tidak bisa dihubungi sampai servis selesai.')->assertOk();

        $detail = $this->detail();
        $this->assertSame(DetailSparepart::PERSETUJUAN_DITOLAK, $detail->status_persetujuan);
        $this->assertSame('Pelanggan tidak bisa dihubungi sampai servis selesai.', $detail->alasan_pelanggan);
        $this->assertSame(10, $this->oli->fresh()->stok);
        $this->assertSame(0, app(PersetujuanTambahanService::class)->jumlahMenunggu($this->pesanan));
    }

    public function test_catat_jawaban_tidak_untuk_item_yang_sudah_diputuskan_atau_pemilik(): void
    {
        $this->catat();
        $this->catatJawaban(true, null, User::factory()->pemilik()->create())->assertForbidden();

        $this->putuskan($this->detail(), 'tolak')->assertOk();
        $this->catatJawaban(true)->assertStatus(422);
        $this->assertSame(DetailSparepart::PERSETUJUAN_DITOLAK, $this->detail()->status_persetujuan);
    }

    public function test_sparepart_yang_sudah_dijawab_tidak_diproses_scheduler(): void
    {
        $this->catat();
        $this->putuskan($this->detail(), 'setujui')->assertOk();
        $this->travel(3)->hours();

        $this->artisan('persetujuan:kedaluwarsa')->assertSuccessful();

        $this->assertSame(DetailSparepart::PERSETUJUAN_DISETUJUI, $this->detail()->status_persetujuan);
        $this->assertSame(8, $this->oli->fresh()->stok);
    }

    private function catatJawaban(bool $setuju, ?string $alasan = null, ?User $sebagai = null): TestResponse
    {
        return $this->actingAs($sebagai ?? $this->admin)->postJson(
            "/admin/pesanan/{$this->pesanan->id_pesanan}/sparepart/{$this->detail()->id_detail}/jawaban",
            array_filter(['setuju' => $setuju, 'alasan' => $alasan], fn ($v) => $v !== null),
        );
    }

    private function jumlahNotifikasi(string $judul): int
    {
        return Notifikasi::where('id_pesanan', $this->pesanan->id_pesanan)->where('judul', $judul)->count();
    }
}
