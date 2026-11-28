<?php

namespace Tests\Feature\Api\V1;

use App\Models\DetailLayanan;
use App\Models\JenisLayanan;
use App\Models\Mekanik;
use App\Models\MetodeBayar;
use App\Models\Mobil;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\Sparepart;
use App\Models\User;
use App\Services\JasaTambahanService;
use App\Services\SparepartService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Booking servis (konsep_api.md § 6.1) — endpoint pusat sistem.
 */
class PesananBookingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Pelanggan $pelanggan;

    private Mobil $mobil;

    private SlotJadwal $slot;

    private JenisLayanan $oli;

    private JenisLayanan $rem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->pelanggan()->create(['email' => 'budi@example.com']);
        $this->pelanggan = $this->user->pelanggan;

        $this->mobil = Mobil::create([
            'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'plat_nomor' => 'N 1234 AB',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2018,
        ]);

        $this->slot = SlotJadwal::create([
            'tanggal' => today()->addDays(3)->toDateString(),
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:00',
            'kapasitas' => 1,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->oli = JenisLayanan::create([
            'nama_layanan' => 'Ganti Oli Mesin',
            'harga_jasa' => 150000,
            'estimasi_menit' => 45,
        ]);

        $this->rem = JenisLayanan::create([
            'nama_layanan' => 'Servis Rem',
            'harga_jasa' => 120000,
            'estimasi_menit' => 60,
        ]);
    }

    private function payload(array $override = []): array
    {
        return [
            'id_mobil' => $this->mobil->id_mobil,
            'id_slot' => $this->slot->id_slot,
            'keluhan' => 'Mesin bergetar saat idling, oli sudah 6000 km',
            'detail_layanan' => [
                ['id_layanan' => $this->oli->id_layanan, 'jumlah' => 1],
                ['id_layanan' => $this->rem->id_layanan, 'jumlah' => 1],
            ],
            ...$override,
        ];
    }

    /** Garansi baru mulai setelah lunas, jadi pesanan asal di test dibayar dulu. */
    private function lunas(Pesanan $pesanan, string|Carbon $waktu = 'now'): void
    {
        $tunai = MetodeBayar::firstOrCreate(['nama_metode' => 'Tunai di Bengkel'], ['jenis' => 'tunai', 'aktif' => true]);
        Pembayaran::create([
            'id_pesanan' => $pesanan->id_pesanan, 'id_metode' => $tunai->id_metode, 'jumlah' => $pesanan->total_biaya,
            'status_bayar' => Pembayaran::STATUS_LUNAS, 'waktu_bayar' => Carbon::parse($waktu, 'UTC'),
        ]);
    }

    public function test_garansi_terhubung_ke_pesanan_asal_dan_berakhir_hari_ke_lima_belas(): void
    {
        $asal = Pesanan::create([
            'kode_pesanan' => 'PMM-TEST-ASAL', 'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'id_mobil' => $this->mobil->id_mobil, 'keluhan' => 'Rem masih berbunyi',
            'status' => Pesanan::STATUS_SELESAI, 'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0, 'waktu_pesan' => now()->subDays(3),
        ]);
        $asal->riwayatStatus()->create(['status' => Pesanan::STATUS_SELESAI, 'jenis_peristiwa' => 'status_changed', 'waktu' => now()->subDay()]);
        $this->lunas($asal);
        $response = $this->actingAs($this->user)->postJson("/api/v1/pesanan/{$asal->id_pesanan}/garansi", [
            'keluhan' => 'Rem masih berbunyi', 'id_slot' => $this->slot->id_slot,
        ])->assertCreated();
        $garansi = Pesanan::findOrFail($response->json('data.id_pesanan'));
        $this->assertSame($asal->id_pesanan, $garansi->id_pesanan_asal);
        $garansi->update(['status' => Pesanan::STATUS_DITERIMA]);
        $jasa = app(JasaTambahanService::class)->tambah($garansi, $this->oli->id_layanan, 'Pemeriksaan rem');
        $this->assertEquals(0, $jasa->harga_jasa);
        $this->assertEquals(0, $jasa->subtotal);
        // Jasa garansi gratis tidak perlu dijawab pelanggan, sama seperti servis ulang.
        $this->assertSame(DetailLayanan::PERSETUJUAN_DISETUJUI, $jasa->status_persetujuan);
        $this->assertNull($jasa->batas_jawab_at);
        $sparepart = Sparepart::create(['nama' => 'Kampas Rem', 'satuan' => 'set', 'harga' => 100000, 'stok' => 4, 'stok_minimal' => 1]);
        $detail = app(SparepartService::class)->catatPemakaian($garansi, $sparepart->id_sparepart, 1);
        $this->actingAs($this->user)->postJson("/api/v1/pesanan/{$garansi->id_pesanan}/sparepart/{$detail->id_detail}/setujui")->assertOk();
        $this->assertEquals(100000, $garansi->fresh()->total_biaya);
        $this->actingAs($this->user)->getJson("/api/v1/pesanan/{$garansi->id_pesanan}/nota")
            ->assertJsonPath('data.pesanan_asal.kode_pesanan', 'PMM-TEST-ASAL');
        $this->actingAs($this->user)->getJson("/api/v1/pesanan/{$garansi->id_pesanan}")
            ->assertJsonPath('data.pesanan_asal.kode_pesanan', 'PMM-TEST-ASAL');
        $this->travel(15)->days();
        $this->actingAs($this->user)->postJson("/api/v1/pesanan/{$asal->id_pesanan}/garansi", [
            'keluhan' => 'Rem masih berbunyi', 'id_slot' => $this->slot->id_slot,
        ])->assertUnprocessable()->assertJsonPath('data.kode', 'GARANSI_TIDAK_BERLAKU');
    }

    public function test_bukan_garansi_mengembalikan_jasa_ke_harga_normal_dan_menunggu_jawaban(): void
    {
        $asal = Pesanan::create([
            'kode_pesanan' => 'PMM-ASAL-BUKAN', 'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'id_mobil' => $this->mobil->id_mobil, 'keluhan' => 'Rem masih berbunyi',
            'status' => Pesanan::STATUS_SELESAI, 'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0, 'waktu_pesan' => now()->subDay(),
        ]);
        $this->lunas($asal);
        $id = $this->actingAs($this->user)->postJson("/api/v1/pesanan/{$asal->id_pesanan}/garansi", [
            'keluhan' => 'Rem masih berbunyi', 'id_slot' => $this->slot->id_slot,
        ])->assertCreated()->json('data.id_pesanan');
        $garansi = Pesanan::findOrFail($id);
        $garansi->update(['status' => Pesanan::STATUS_DITERIMA]);
        $jasa = app(JasaTambahanService::class)->tambah($garansi, $this->oli->id_layanan, 'Pemeriksaan rem');
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->postJson(route('admin.pesanan.bukan-garansi', $garansi), ['alasan' => 'Rem aus karena pemakaian, bukan pekerjaan lama'])
            ->assertOk();
        $jasa->refresh();
        $this->assertEquals(150000, $jasa->subtotal);
        $this->assertSame(DetailLayanan::PERSETUJUAN_MENUNGGU, $jasa->status_persetujuan);
        $this->actingAs($this->user)->getJson('/api/v1/pesanan')
            ->assertJsonPath('data.0.bukan_garansi', true);
    }

    public function test_alasan_garansi_dikirim_bila_tombol_tidak_bisa_dipakai(): void
    {
        $asal = Pesanan::create([
            'kode_pesanan' => 'PMM-ASAL-ALASAN', 'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'id_mobil' => $this->mobil->id_mobil, 'keluhan' => 'Rem masih berbunyi',
            'status' => Pesanan::STATUS_SELESAI, 'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0, 'waktu_pesan' => now()->subDay(),
        ]);
        $this->lunas($asal);
        $lihat = fn () => $this->actingAs($this->user)->getJson("/api/v1/pesanan/{$asal->id_pesanan}")->assertOk();
        $lihat()->assertJsonPath('data.dapat_ajukan_garansi', true)->assertJsonPath('data.alasan_garansi', null);
        $lain = Pesanan::create([
            'kode_pesanan' => 'PMM-AKTIF-ALASAN', 'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'id_mobil' => $this->mobil->id_mobil, 'keluhan' => 'Perlu pemeriksaan',
            'status' => Pesanan::STATUS_MENUNGGU, 'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0, 'waktu_pesan' => now(),
        ]);
        $lihat()->assertJsonPath('data.alasan_garansi', 'Mobil sedang dalam pesanan PMM-AKTIF-ALASAN.');
        $lain->update(['status' => Pesanan::STATUS_SELESAI, 'id_pesanan_asal' => $asal->id_pesanan]);
        $lihat()->assertJsonPath('data.alasan_garansi', 'Garansi untuk pesanan ini sudah diajukan (PMM-AKTIF-ALASAN).');
    }

    public function test_garansi_yang_sudah_diajukan_tidak_bisa_diajukan_lagi(): void
    {
        $asal = Pesanan::create([
            'kode_pesanan' => 'PMM-ASAL-ULANG', 'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'id_mobil' => $this->mobil->id_mobil, 'keluhan' => 'Rem masih berbunyi',
            'status' => Pesanan::STATUS_SELESAI, 'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0, 'waktu_pesan' => now()->subDay(),
        ]);
        $asal->riwayatStatus()->create(['status' => Pesanan::STATUS_SELESAI, 'jenis_peristiwa' => 'status_changed', 'waktu' => now()]);
        $this->lunas($asal);
        $garansi = Pesanan::create([
            'kode_pesanan' => 'PMM-GARANSI-LAMA', 'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'id_mobil' => $this->mobil->id_mobil, 'id_pesanan_asal' => $asal->id_pesanan,
            'keluhan' => 'Rem masih berbunyi', 'status' => Pesanan::STATUS_SELESAI,
            'kanal_pesan' => Pesanan::KANAL_MOBILE, 'total_biaya' => 0, 'waktu_pesan' => now(),
        ]);
        $this->actingAs($this->user)->getJson("/api/v1/pesanan/{$asal->id_pesanan}")
            ->assertOk()->assertJsonPath('data.dapat_ajukan_garansi', false);
        $this->actingAs($this->user)->postJson("/api/v1/pesanan/{$asal->id_pesanan}/garansi", [
            'keluhan' => 'Rem masih berbunyi', 'id_slot' => $this->slot->id_slot,
        ])->assertUnprocessable()->assertJsonPath('data.kode', 'GARANSI_TIDAK_BERLAKU')
            ->assertJsonPath('message', 'Garansi untuk pesanan ini sudah diajukan (PMM-GARANSI-LAMA).');
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.pesanan.show', $asal))->assertOk()->assertDontSee('Buat Garansi');
    }

    public function test_pesan_garansi_menjelaskan_status_dan_tanggal_berakhir(): void
    {
        $asal = Pesanan::create([
            'kode_pesanan' => 'PMM-ASAL-PESAN', 'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'id_mobil' => $this->mobil->id_mobil, 'keluhan' => 'Rem masih berbunyi',
            'status' => Pesanan::STATUS_DIKERJAKAN, 'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0, 'waktu_pesan' => now(),
        ]);
        $kirim = fn () => $this->actingAs($this->user)->postJson("/api/v1/pesanan/{$asal->id_pesanan}/garansi", [
            'keluhan' => 'Rem masih berbunyi', 'id_slot' => $this->slot->id_slot,
        ]);
        $kirim()->assertUnprocessable()->assertJsonPath('message', 'Garansi hanya untuk pesanan yang sudah selesai.');
        $asal->update(['status' => Pesanan::STATUS_SELESAI]);
        $asal->riwayatStatus()->create(['status' => Pesanan::STATUS_SELESAI, 'jenis_peristiwa' => 'status_changed', 'waktu' => '2026-11-08 18:00:00']);
        $kirim()->assertUnprocessable()->assertJsonPath('message', 'Garansi berlaku setelah pesanan lunas.');
        $this->lunas($asal, '2026-11-08 18:00:00');
        $this->travelTo(Carbon::parse('2026-11-24 00:00:00', 'UTC'));
        $kirim()->assertUnprocessable()->assertJsonPath('message', 'Garansi berakhir 23 Nov 2026.')
            ->assertJsonPath('data.garansi_sampai', '2026-11-22T18:00:00Z');
        $asal->update(['id_pesanan_asal' => Pesanan::create([
            'kode_pesanan' => 'PMM-ASAL-LAIN', 'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'id_mobil' => $this->mobil->id_mobil, 'keluhan' => 'Rem masih berbunyi',
            'status' => Pesanan::STATUS_SELESAI, 'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0, 'waktu_pesan' => now(),
        ])->id_pesanan]);
        $kirim()->assertUnprocessable()->assertJsonPath('message', 'Pesanan garansi tidak dapat digaransi lagi.');
    }

    public function test_pesan_blokir_menampilkan_tanggal_wib(): void
    {
        $this->travelTo(Carbon::parse('2026-11-16 18:00:00', 'UTC'));
        foreach ([10, 5, 1] as $hari) {
            Pesanan::create([
                'kode_pesanan' => 'PMM-BLOKIR-'.$hari, 'id_pelanggan' => $this->pelanggan->id_pelanggan,
                'id_mobil' => $this->mobil->id_mobil, 'keluhan' => 'Mesin berbunyi',
                'status' => Pesanan::STATUS_DIBATALKAN, 'kanal_pesan' => Pesanan::KANAL_MOBILE,
                'total_biaya' => 0, 'waktu_pesan' => now()->subDays($hari), 'tidak_datang_at' => now()->subDays($hari),
            ]);
        }
        $this->actingAs($this->user)->postJson('/api/v1/pesanan', $this->payload())
            ->assertUnprocessable()->assertJsonPath('message', 'Booking diblokir sampai 16 Des 2026 karena 3 kali tidak datang. Hubungi bengkel.')
            ->assertJsonPath('data.diblokir_sampai', '2026-12-15T18:00:00Z');
    }

    public function test_garansi_tidak_tersedia_jika_mobil_memiliki_pesanan_aktif(): void
    {
        $asal = Pesanan::create([
            'kode_pesanan' => 'PMM-ASAL-AKTIF', 'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'id_mobil' => $this->mobil->id_mobil, 'keluhan' => 'Rem masih berbunyi',
            'status' => Pesanan::STATUS_SELESAI, 'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0, 'waktu_pesan' => now()->subDay(),
        ]);
        $asal->riwayatStatus()->create(['status' => Pesanan::STATUS_SELESAI, 'jenis_peristiwa' => 'status_changed', 'waktu' => now()]);
        $this->lunas($asal);
        $this->actingAs($this->user)->getJson("/api/v1/pesanan/{$asal->id_pesanan}")
            ->assertOk()->assertJsonPath('data.dapat_ajukan_garansi', true);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.pesanan.show', $asal))->assertOk()->assertSee('Buat Garansi');
        Pesanan::create([
            'kode_pesanan' => 'PMM-AKTIF-LAIN', 'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'id_mobil' => $this->mobil->id_mobil, 'keluhan' => 'Perlu pemeriksaan',
            'status' => Pesanan::STATUS_MENUNGGU, 'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0, 'waktu_pesan' => now(),
        ]);
        $this->actingAs($this->user)->getJson("/api/v1/pesanan/{$asal->id_pesanan}")
            ->assertOk()->assertJsonPath('data.dapat_ajukan_garansi', false);
        $this->actingAs($this->user)->postJson("/api/v1/pesanan/{$asal->id_pesanan}/garansi", [
            'keluhan' => 'Rem masih berbunyi', 'id_slot' => $this->slot->id_slot,
        ])->assertUnprocessable()->assertJsonPath('data.kode', 'MOBIL_SEDANG_DIPESAN');
        $this->actingAs($admin)->get(route('admin.pesanan.show', $asal))->assertOk()->assertDontSee('Buat Garansi');
    }

    public function test_admin_membuat_garansi_tercatat_sebagai_pesanan_web(): void
    {
        $asal = Pesanan::create([
            'kode_pesanan' => 'PMM-TEST-WEB', 'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'id_mobil' => $this->mobil->id_mobil, 'keluhan' => 'Rem masih berbunyi',
            'status' => Pesanan::STATUS_SELESAI, 'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0, 'waktu_pesan' => now()->subDay(),
        ]);
        $asal->riwayatStatus()->create(['status' => Pesanan::STATUS_SELESAI, 'jenis_peristiwa' => 'status_changed', 'waktu' => now()]);
        $this->lunas($asal);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.pesanan.create', ['garansi' => $asal->id_pesanan]))
            ->assertOk()->assertSee('Garansi dari PMM-TEST-WEB')->assertSee('Rp 0');
        $this->actingAs($admin)->postJson(route('admin.pesanan.store'), [
            'id_pelanggan' => $this->pelanggan->id_pelanggan, 'id_mobil' => $this->mobil->id_mobil,
            'id_pesanan_asal' => $asal->id_pesanan, 'id_slot' => $this->slot->id_slot,
            'keluhan' => 'Rem masih berbunyi',
        ])->assertCreated();
        $baru = Pesanan::where('id_pesanan_asal', $asal->id_pesanan)->firstOrFail();
        $this->assertSame(Pesanan::KANAL_WEB, $baru->kanal_pesan);
        $this->assertSame($admin->id_user, $baru->riwayatStatus()->first()->diubah_oleh);
    }

    public function test_tiga_tidak_datang_memblokir_booking_sampai_dimaafkan(): void
    {
        $pesanan = [];
        foreach ([10, 5, 1] as $hari) {
            $pesanan[] = Pesanan::create([
                'kode_pesanan' => 'PMM-TEST-'.$hari,
                'id_pelanggan' => $this->pelanggan->id_pelanggan,
                'id_mobil' => $this->mobil->id_mobil,
                'keluhan' => 'Mesin berbunyi',
                'status' => Pesanan::STATUS_DIBATALKAN,
                'kanal_pesan' => Pesanan::KANAL_MOBILE,
                'total_biaya' => 0,
                'waktu_pesan' => now()->subDays($hari),
                'tidak_datang_at' => now()->subDays($hari),
            ]);
        }

        $this->actingAs($this->user)->postJson('/api/v1/pesanan', $this->payload())
            ->assertUnprocessable()->assertJsonPath('data.kode', 'BOOKING_DIBLOKIR');

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->patchJson(route('admin.pesanan.maafkan', $pesanan[0]))->assertOk();

        $this->actingAs($this->user)->postJson('/api/v1/pesanan', $this->payload())->assertCreated();
    }

    public function test_ringkasan_pesanan_mengirim_salinan_kendaraan(): void
    {
        $id = $this->actingAs($this->user)->postJson('/api/v1/pesanan', $this->payload())
            ->assertCreated()->json('data.id_pesanan');
        Pesanan::findOrFail($id)->forceFill(['merk' => 'Honda', 'tipe' => 'Jazz', 'plat_nomor' => 'N 4321 CD'])->save();

        $this->actingAs($this->user)->getJson('/api/v1/pesanan')->assertOk()
            ->assertJsonPath('data.0.mobil.merk', 'Honda')
            ->assertJsonPath('data.0.mobil.tipe', 'Jazz')
            ->assertJsonPath('data.0.mobil.plat_nomor', 'N 4321 CD');
    }

    public function test_pelanggan_dapat_mengajukan_pesanan(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Pesanan berhasil diajukan')
            ->assertJsonPath('data.status', Pesanan::STATUS_MENUNGGU)
            // total 150000 + 120000
            ->assertJsonPath('data.total_biaya', 270000)
            ->assertJsonCount(2, 'data.detail_layanan')
            ->assertJsonStructure(['data' => [
                'id_pesanan', 'kode_pesanan', 'status', 'keluhan', 'waktu_pesan',
                'slot' => ['id_slot', 'tanggal', 'jam_mulai', 'jam_selesai'],
                'detail_layanan' => [['id_layanan', 'nama_layanan', 'jumlah', 'harga_jasa', 'subtotal']],
                'total_biaya',
            ]]);
    }

    public function test_order_timestamps_are_utc_iso8601_in_create_list_detail_and_history(): void
    {
        $now = Carbon::create(2026, 9, 21, 10, 0, 0, 'UTC');
        Carbon::setTestNow($now);

        try {
            $expected = '2026-09-21T10:00:00Z';
            $id = $this->actingAs($this->user)
                ->postJson('/api/v1/pesanan', $this->payload())
                ->assertCreated()
                ->assertJsonPath('data.waktu_pesan', $expected)
                ->json('data.id_pesanan');

            $this->actingAs($this->user)
                ->getJson('/api/v1/pesanan')
                ->assertOk()
                ->assertJsonPath('data.0.waktu_pesan', $expected);

            $this->actingAs($this->user)
                ->getJson("/api/v1/pesanan/{$id}")
                ->assertOk()
                ->assertJsonPath('data.status_terakhir_diubah', $expected);

            $this->actingAs($this->user)
                ->getJson("/api/v1/pesanan/{$id}/riwayat-status")
                ->assertOk()
                ->assertJsonPath('data.riwayat.0.waktu', $expected);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_booking_menaikkan_kuota_terpakai_dan_mencatat_riwayat(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/pesanan', $this->payload())->assertCreated();

        $this->assertSame(1, $this->slot->fresh()->terisi);

        $pesanan = Pesanan::firstOrFail();
        $this->assertSame(Pesanan::KANAL_MOBILE, $pesanan->kanal_pesan);
        $this->assertSame(Pesanan::STATUS_MENUNGGU, $pesanan->status);

        // Riwayat status pertama wajib tercatat.
        $this->assertDatabaseHas('tb_riwayat_status', [
            'id_pesanan' => $pesanan->id_pesanan,
            'status' => Pesanan::STATUS_MENUNGGU,
        ]);
    }

    public function test_kode_pesanan_mengikuti_format_pmm_tanggal_urut(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload());

        $response->assertCreated();

        $diharapkan = 'PMM-'.$this->slot->tanggal->format('Ymd').'-001';
        $this->assertSame($diharapkan, $response->json('data.kode_pesanan'));

        // Pesanan kedua pada tanggal sama melanjutkan urutannya.
        $slot2 = SlotJadwal::create([
            'tanggal' => $this->slot->tanggal->toDateString(),
            'jam_mulai' => '10:00',
            'jam_selesai' => '12:00',
            'kapasitas' => 1,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        // Mobil pertama masih punya pesanan aktif, jadi pakai mobil kedua.
        $mobil2 = $this->pelanggan->mobil()->create([
            'plat_nomor' => 'N 9876 ZX', 'merk' => 'Honda', 'tipe' => 'Jazz', 'tahun' => 2019,
        ]);

        $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload(['id_slot' => $slot2->id_slot, 'id_mobil' => $mobil2->id_mobil]))
            ->assertCreated()
            ->assertJsonPath('data.kode_pesanan', 'PMM-'.$this->slot->tanggal->format('Ymd').'-002');
    }

    public function test_satu_layanan_hanya_dapat_dipesan_satu_kali(): void
    {
        $errors = $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload([
                'detail_layanan' => [['id_layanan' => $this->oli->id_layanan, 'jumlah' => 20]],
            ]))
            ->assertStatus(422)
            ->json('data.errors');

        $this->assertSame(
            'Setiap layanan hanya dapat dipesan satu kali per mobil.',
            $errors['detail_layanan.0.jumlah'][0] ?? null,
        );

        $this->assertSame(0, Pesanan::count());
    }

    public function test_mobil_dengan_pesanan_aktif_tidak_dapat_dipesan_lagi(): void
    {
        $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload())
            ->assertCreated();

        $slot2 = SlotJadwal::create([
            'tanggal' => $this->slot->tanggal->toDateString(),
            'jam_mulai' => '13:00',
            'jam_selesai' => '15:00',
            'kapasitas' => 2,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload(['id_slot' => $slot2->id_slot]))
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'MOBIL_SEDANG_DIPESAN');

        $this->assertSame(1, Pesanan::count());
        $this->assertSame(0, $slot2->fresh()->terisi);
    }

    public function test_mobil_dapat_dipesan_lagi_setelah_pesanan_lama_dibatalkan(): void
    {
        $id = $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload())
            ->assertCreated()
            ->json('data.id_pesanan');

        $this->actingAs($this->user)->patchJson("/api/v1/pesanan/{$id}/batal")->assertOk();

        $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload())
            ->assertCreated();
    }

    public function test_booking_ulang_slot_terakhir_ditolak_kuota_penuh(): void
    {
        // Kapasitas slot ini 1 — booking pertama menghabiskannya.
        $this->actingAs($this->user)->postJson('/api/v1/pesanan', $this->payload())->assertCreated();

        $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload())
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Slot tidak tersedia. Silakan pilih slot lain.')
            ->assertJsonPath('data.kode', 'SLOT_TIDAK_TERSEDIA')
            ->assertJsonPath('data.alasan', SlotJadwal::ALASAN_PENUH);

        // Tidak ada pesanan kedua yang tercipta.
        $this->assertDatabaseCount('tb_pesanan', 1);
    }

    public function test_booking_slot_ditutup_ditolak(): void
    {
        $this->slot->update(['status' => SlotJadwal::STATUS_DITUTUP]);

        $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload())
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'SLOT_TIDAK_TERSEDIA')
            ->assertJsonPath('data.alasan', SlotJadwal::ALASAN_DITUTUP);
    }

    public function test_booking_slot_yang_sudah_lewat_ditolak(): void
    {
        $this->slot->update(['tanggal' => today()->subDay()->toDateString()]);

        $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload())
            ->assertStatus(422)
            ->assertJsonPath('data.alasan', SlotJadwal::ALASAN_LEWAT);
    }

    public function test_mobil_milik_pelanggan_lain_ditolak(): void
    {
        $lain = User::factory()->pelanggan()->create();
        $mobilLain = Mobil::create([
            'id_pelanggan' => $lain->pelanggan->id_pelanggan,
            'plat_nomor' => 'N 9999 ZZ',
            'merk' => 'Honda',
            'tipe' => 'Brio',
            'tahun' => 2020,
        ]);

        $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload(['id_mobil' => $mobilLain->id_mobil]))
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'MOBIL_TIDAK_TERSEDIA')
            ->assertJsonPath('data.errors.id_mobil.0', 'Mobil tidak ditemukan pada akun Anda.');

        // Kuota slot tidak boleh terpakai saat booking gagal.
        $this->assertSame(0, $this->slot->fresh()->terisi);
    }

    public function test_pesanan_boleh_tanpa_layanan_cukup_keluhan(): void
    {
        // Pelanggan yang belum tahu kerusakannya cukup menulis keluhan;
        // layanan dan sparepart ditetapkan bengkel setelah diagnosa.
        $payload = $this->payload();
        unset($payload['detail_layanan']);

        $id = $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $payload)
            ->assertCreated()
            ->json('data.id_pesanan');

        $pesanan = Pesanan::findOrFail($id);
        $this->assertSame(0, $pesanan->detailLayanan()->count());
        $this->assertEquals(0, (float) $pesanan->total_biaya);
    }

    public function test_keluhan_tetap_wajib_diisi(): void
    {
        $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload(['keluhan' => '', 'detail_layanan' => []]))
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'UNPROCESSABLE_CONTENT');
    }

    public function test_kuota_tidak_terpakai_bila_transaksi_gagal(): void
    {
        // id_layanan tidak ada → validasi gagal sebelum transaksi.
        $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload([
                'detail_layanan' => [['id_layanan' => 99999, 'jumlah' => 1]],
            ]))
            ->assertStatus(422);

        $this->assertSame(0, $this->slot->fresh()->terisi);
        $this->assertDatabaseCount('tb_pesanan', 0);
    }

    public function test_riwayat_pesanan_terbaru_dulu_dan_berhalaman(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/pesanan', $this->payload())->assertCreated();

        $response = $this->actingAs($this->user)->getJson('/api/v1/pesanan');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Riwayat pesanan')
            ->assertJsonStructure([
                'data' => [['id_pesanan', 'kode_pesanan', 'tanggal_slot', 'jam_mulai', 'jam_selesai', 'status', 'total_biaya', 'waktu_pesan']],
                'meta' => ['total', 'per_page', 'current_page', 'last_page'],
            ]);
    }

    public function test_riwayat_dapat_disaring_berdasarkan_status(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/pesanan', $this->payload())->assertCreated();

        $this->actingAs($this->user)
            ->getJson('/api/v1/pesanan?status=selesai')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($this->user)
            ->getJson('/api/v1/pesanan?status=menunggu')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_riwayat_dapat_disaring_beberapa_status_sekaligus(): void
    {
        foreach ([Pesanan::STATUS_MENUNGGU, Pesanan::STATUS_DIKERJAKAN, Pesanan::STATUS_SELESAI, Pesanan::STATUS_DIBATALKAN] as $i => $status) {
            Pesanan::create([
                'kode_pesanan' => 'PMM-20261001-00'.($i + 1),
                'id_pelanggan' => $this->pelanggan->id_pelanggan,
                'id_mobil' => $this->mobil->id_mobil,
                'keluhan' => 'Mesin bergetar saat idling',
                'status' => $status,
                'total_biaya' => 0,
                'waktu_pesan' => now()->subMinutes($i),
            ]);
        }

        $this->actingAs($this->user)
            ->getJson('/api/v1/pesanan?status=menunggu,diterima,dikerjakan&per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.status', Pesanan::STATUS_DIKERJAKAN);
    }

    public function test_status_tidak_dikenal_dalam_daftar_ditolak(): void
    {
        $this->actingAs($this->user)
            ->getJson('/api/v1/pesanan?status=menunggu,hilang')
            ->assertStatus(422);
    }

    public function test_pelanggan_tidak_bisa_melihat_pesanan_pelanggan_lain(): void
    {
        $lain = User::factory()->pelanggan()->create();
        $pesananLain = Pesanan::create([
            'kode_pesanan' => 'PMM-20260101-001',
            'id_pelanggan' => $lain->pelanggan->id_pelanggan,
            'id_mobil' => Mobil::create([
                'id_pelanggan' => $lain->pelanggan->id_pelanggan,
                'plat_nomor' => 'N 7777 XX',
                'merk' => 'Daihatsu',
                'tipe' => 'Xenia',
                'tahun' => 2015,
            ])->id_mobil,
            'keluhan' => 'Keluhan orang lain',
            'status' => Pesanan::STATUS_MENUNGGU,
            'total_biaya' => 0,
            'waktu_pesan' => now(),
        ]);

        // 403 FORBIDDEN, bukan 404 — sesuai kontrak.
        $this->actingAs($this->user)
            ->getJson("/api/v1/pesanan/{$pesananLain->id_pesanan}")
            ->assertStatus(403)
            ->assertJsonPath('data.kode', 'FORBIDDEN');
    }

    public function test_detail_pesanan_memuat_relasi_lengkap(): void
    {
        $id = $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload())
            ->json('data.id_pesanan');

        $this->actingAs($this->user)
            ->getJson("/api/v1/pesanan/{$id}")
            ->assertOk()
            ->assertJsonPath('message', 'Detail pesanan')
            ->assertJsonPath('data.dapat_dibatalkan', true)
            ->assertJsonStructure(['data' => [
                'id_pesanan', 'kode_pesanan', 'status', 'status_terakhir_diubah', 'keluhan',
                'mobil' => ['id', 'plat_nomor', 'merk', 'tipe', 'tahun'],
                'slot' => ['id_slot', 'tanggal', 'jam_mulai', 'jam_selesai'],
                'detail_layanan', 'detail_sparepart', 'total_biaya', 'penugasan',
            ]])
            ->assertJsonPath('data.penugasan', []);
    }

    public function test_detail_pesanan_serializes_assignment_datetimes_as_utc_z(): void
    {
        $id = $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload())
            ->json('data.id_pesanan');
        $mekanik = Mekanik::create([
            'nama' => 'Mekanik Timestamp',
            'no_hp' => '081234567890',
            'aktif' => true,
        ]);
        Pengerjaan::create([
            'id_pesanan' => $id,
            'id_mekanik' => $mekanik->id_mekanik,
            'waktu_mulai' => '2026-09-21 10:00:00',
            'waktu_selesai' => '2026-09-21 12:00:00',
        ]);

        $this->actingAs($this->user)
            ->getJson("/api/v1/pesanan/{$id}")
            ->assertOk()
            ->assertJsonPath('data.penugasan.0.waktu_mulai', '2026-09-21T10:00:00Z')
            ->assertJsonPath('data.penugasan.0.waktu_selesai', '2026-09-21T12:00:00Z');
    }

    public function test_detail_pesanan_preserves_null_assignment_timestamps(): void
    {
        $id = $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload())
            ->json('data.id_pesanan');
        $mekanik = Mekanik::create([
            'nama' => 'Mekanik Belum Mulai',
            'no_hp' => '081234567891',
            'aktif' => true,
        ]);
        Pengerjaan::create([
            'id_pesanan' => $id,
            'id_mekanik' => $mekanik->id_mekanik,
            'waktu_mulai' => null,
            'waktu_selesai' => null,
        ]);

        $this->actingAs($this->user)
            ->getJson("/api/v1/pesanan/{$id}")
            ->assertOk()
            ->assertJsonPath('data.penugasan.0.waktu_mulai', null)
            ->assertJsonPath('data.penugasan.0.waktu_selesai', null);
    }

    public function test_riwayat_status_pesanan_urut_menaik(): void
    {
        $id = $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload())
            ->json('data.id_pesanan');

        $this->actingAs($this->user)
            ->getJson("/api/v1/pesanan/{$id}/riwayat-status")
            ->assertOk()
            ->assertJsonPath('message', 'Riwayat status pesanan')
            ->assertJsonPath('data.riwayat.0.status', Pesanan::STATUS_MENUNGGU)
            ->assertJsonStructure(['data' => ['id_pesanan', 'kode_pesanan', 'riwayat' => [['status', 'waktu']]]]);
    }

    public function test_nota_menampilkan_rincian_jasa_dan_total(): void
    {
        $id = $this->actingAs($this->user)
            ->postJson('/api/v1/pesanan', $this->payload())
            ->json('data.id_pesanan');

        $this->actingAs($this->user)
            ->getJson("/api/v1/pesanan/{$id}/nota")
            ->assertOk()
            ->assertJsonPath('message', 'Nota pesanan')
            ->assertJsonPath('data.subtotal_jasa', 270000)
            ->assertJsonPath('data.subtotal_sparepart', 0)
            ->assertJsonPath('data.total_biaya', 270000)
            ->assertJsonStructure(['data' => ['id_pesanan', 'kode_pesanan', 'mobil', 'detail_layanan', 'detail_sparepart']]);
    }
}
