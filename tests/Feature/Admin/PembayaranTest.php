<?php

namespace Tests\Feature\Admin;

use App\Models\Mekanik;
use App\Models\MetodeBayar;
use App\Models\Mobil;
use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\RiwayatStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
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

    /**
     * Nota mencatat kapan servis selesai, bukan jadwal kedatangan: mobil bisa
     * datang lebih awal, dan pesanan walk-in tidak punya slot sama sekali.
     */
    public function test_nota_mencatat_waktu_selesai_servis_walau_tanpa_slot(): void
    {
        $this->pesanan->update(['id_slot' => null]);
        $this->pesanan->riwayatStatus()->create([
            'status' => Pesanan::STATUS_SELESAI,
            'keterangan' => 'Pengerjaan selesai.',
            'waktu' => '2026-09-10 05:30:00',
        ]);

        $this->actingAs($this->pelanggan)
            ->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}/nota")
            ->assertOk()
            ->assertJsonPath('data.tanggal_slot', null)
            ->assertJsonPath('data.waktu_selesai', '2026-09-10T05:30:00Z');
    }

    /** Nota menulis nama pelanggan dan tim mekanik, penanggung jawab lebih dulu. */
    public function test_nota_menampilkan_nama_pelanggan_dan_mekanik(): void
    {
        $andi = Mekanik::create(['nama' => 'Andi Wijaya', 'aktif' => true]);
        $budi = Mekanik::create(['nama' => 'Budi Santoso', 'aktif' => true]);
        $this->pesanan->pengerjaan()->create(['id_mekanik' => $budi->id_mekanik, 'peran' => 'pembantu', 'dicatat_oleh' => $this->admin->id_user]);
        $this->pesanan->pengerjaan()->create(['id_mekanik' => $andi->id_mekanik, 'peran' => 'penanggung_jawab', 'dicatat_oleh' => $this->admin->id_user]);

        $this->actingAs($this->pelanggan)
            ->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}/nota")
            ->assertOk()
            ->assertJsonPath('data.nama_pelanggan', $this->pelanggan->pelanggan->nama)
            ->assertJsonPath('data.nama_mekanik', 'Andi Wijaya, Budi Santoso');
    }

    private function batalkan(array $data = ['alasan' => 'Salah pilih metode, pelanggan bayar transfer.'], ?User $sebagai = null): TestResponse
    {
        return $this->actingAs($sebagai ?? $this->admin)
            ->deleteJson(route('admin.pesanan.pembayaran.destroy', $this->pesanan), $data);
    }

    public function test_pembayaran_salah_dibatalkan_lalu_dicatat_ulang_dengan_jejak_audit(): void
    {
        $this->catat()->assertOk();
        $transfer = MetodeBayar::create(['nama_metode' => 'Transfer Bank BRI', 'jenis' => 'transfer', 'aktif' => true]);

        $this->batalkan()->assertOk();

        $this->assertDatabaseCount('tb_pembayaran', 0);
        $jejak = $this->pesanan->riwayatStatus()->where('jenis_peristiwa', RiwayatStatus::PERISTIWA_PEMBAYARAN_DIBATALKAN)->sole();
        $this->assertSame($this->admin->id_user, $jejak->diubah_oleh);
        $this->assertStringContainsString('Salah pilih metode', $jejak->keterangan);
        $this->assertSame('Tunai di Bengkel', $jejak->metadata['metode']);
        $this->assertEquals(370000, $jejak->metadata['jumlah']);
        $this->assertSame($this->admin->id_user, $jejak->metadata['dicatat_oleh']);

        // Pelanggan melihat peristiwa ini dengan judulnya sendiri, bukan "Selesai" kedua.
        $this->actingAs($this->pelanggan)
            ->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}/riwayat-status")
            ->assertOk()
            ->assertJsonFragment(['judul' => 'Pembayaran Dibatalkan']);

        $this->catat(['id_metode' => $transfer->id_metode])->assertOk();
        $this->assertSame($transfer->id_metode, $this->pesanan->pembayaran()->value('id_metode'));
    }

    public function test_alasan_pembatalan_pembayaran_wajib_diisi(): void
    {
        $this->catat()->assertOk();

        $this->batalkan(['alasan' => ''])->assertStatus(422)->assertJsonValidationErrors('alasan');
        $this->batalkan(['alasan' => '<script>'])->assertStatus(422)->assertJsonValidationErrors('alasan');

        $this->assertDatabaseCount('tb_pembayaran', 1);
    }

    public function test_membatalkan_pesanan_yang_belum_dibayar_ditolak(): void
    {
        $this->batalkan()->assertStatus(422);

        $this->assertSame(0, $this->pesanan->riwayatStatus()->count());
    }

    public function test_pemilik_tidak_dapat_membatalkan_pembayaran(): void
    {
        $this->catat()->assertOk();

        $this->batalkan(sebagai: User::factory()->pemilik()->create())->assertForbidden();

        $this->assertDatabaseCount('tb_pembayaran', 1);
    }

    public function test_kolom_nota_menggantikan_bukti_transfer(): void
    {
        $this->assertTrue(Schema::hasColumn('tb_pembayaran', 'nota'));
        $this->assertFalse(Schema::hasColumn('tb_pembayaran', 'bukti_transfer'));
    }
}
