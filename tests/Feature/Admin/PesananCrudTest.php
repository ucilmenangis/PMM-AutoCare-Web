<?php

namespace Tests\Feature\Admin;

use App\Models\DetailSparepart;
use App\Models\JenisLayanan;
use App\Models\Mobil;
use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\RiwayatStatus;
use App\Models\SlotJadwal;
use App\Models\Sparepart;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PesananCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 10:00 WIB, sehingga slot besok selalu lolos gate.
        Carbon::setTestNow(Carbon::parse('2026-09-28 03:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_admin_membuat_pesanan_walk_in_tanpa_menyentuh_kuota(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 1111 AA');
        $oli = $this->layanan('Ganti Oli', 150000);
        $tuneUp = $this->layanan('Tune Up', 300000);

        $this->actingAs($admin)
            ->postJson(route('admin.pesanan.store'), [
                'id_pelanggan' => $pelanggan->id_pelanggan,
                'id_mobil' => $mobil->id_mobil,
                'id_slot' => '',
                'keluhan' => 'Mesin kasar',
                'detail_layanan' => [
                    ['id_layanan' => $oli->id_layanan, 'jumlah' => 1],
                    ['jumlah' => 1],
                    ['id_layanan' => $tuneUp->id_layanan, 'jumlah' => 1],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'success');

        $pesanan = Pesanan::sole();

        $this->assertNull($pesanan->id_slot);
        $this->assertSame(Pesanan::STATUS_MENUNGGU, $pesanan->status);
        $this->assertSame(Pesanan::KANAL_WEB, $pesanan->kanal_pesan);
        $this->assertSame('PMM-20260928-001', $pesanan->kode_pesanan);
        $this->assertEquals(450000, (float) $pesanan->total_biaya);
        $this->assertCount(2, $pesanan->detailLayanan);
        $this->assertDatabaseHas('tb_riwayat_status', [
            'id_pesanan' => $pesanan->id_pesanan,
            'status' => Pesanan::STATUS_MENUNGGU,
            'diubah_oleh' => $admin->id_user,
        ]);
        $this->assertSame(1, $pesanan->notifikasi()->count());
    }

    public function test_pesanan_dengan_slot_memakai_kuota_dan_kode_tanggal_slot(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 2222 BB');
        $slot = $this->slot('2026-09-29', '08:00', kapasitas: 2);

        $this->actingAs($admin)
            ->postJson(route('admin.pesanan.store'), $this->payload($pelanggan, $mobil, $slot->id_slot))
            ->assertCreated();

        $this->assertSame(1, $slot->fresh()->terisi);
        $this->assertSame('PMM-20260929-001', Pesanan::sole()->kode_pesanan);
    }

    public function test_admin_membuat_pesanan_tanpa_layanan(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 1818 QQ');
        $payload = $this->payload($pelanggan, $mobil);
        $payload['detail_layanan'] = [['jumlah' => 1]];

        $this->actingAs($admin)
            ->postJson(route('admin.pesanan.store'), $payload)
            ->assertCreated();

        $this->assertSame(0, Pesanan::sole()->detailLayanan()->count());
    }

    /** Mekanik mulai hanya setelah estimasi dijawab: tidak ada yang menunggu dan minimal satu disetujui. */
    public function test_mulai_kerjakan_menunggu_estimasi_disetujui(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 1919 RR');
        $diterima = $this->pesanan($pelanggan, $mobil, status: Pesanan::STATUS_DITERIMA);
        $diterima->update(['datang_at' => now()]);
        $tuneUp = $this->layanan('Tune Up Mesin', 350000);
        $kerjakan = fn () => $this->actingAs($admin)->patchJson(route('admin.pesanan.kerjakan', $diterima));

        $kerjakan()->assertStatus(422)->assertJsonPath('message', fn (string $pesan) => str_contains($pesan, 'belum memiliki jasa atau sparepart yang disetujui'));

        $baris = $diterima->detailLayanan()->create([
            'id_layanan' => $tuneUp->id_layanan, 'jumlah' => 1, 'harga_jasa' => 350000, 'subtotal' => 350000,
            'status_persetujuan' => DetailSparepart::PERSETUJUAN_MENUNGGU,
            'jenis_persetujuan' => DetailSparepart::JENIS_ESTIMASI,
            'batas_jawab_at' => now()->addDay(),
        ]);
        $kerjakan()->assertStatus(422)->assertJsonPath('message', fn (string $pesan) => str_contains($pesan, 'menunggu persetujuan pelanggan'));
        $this->assertSame(Pesanan::STATUS_DITERIMA, $diterima->fresh()->status);

        $baris->update(['status_persetujuan' => DetailSparepart::PERSETUJUAN_DISETUJUI]);
        $kerjakan()->assertOk();
        $this->assertSame(Pesanan::STATUS_DIKERJAKAN, $diterima->fresh()->status);
    }

    public function test_klik_ganda_kerjakan_dan_siap_dicek_hanya_mencatat_sekali(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 2929 ZZ');
        $pesanan = $this->pesanan($pelanggan, $mobil, status: Pesanan::STATUS_DITERIMA);
        $pesanan->update(['datang_at' => now()]);
        $layanan = $this->layanan('Servis Rem', 100000);
        $pesanan->detailLayanan()->create(['id_layanan' => $layanan->id_layanan, 'jumlah' => 1, 'harga_jasa' => 100000, 'subtotal' => 100000]);
        $this->actingAs($admin)->patchJson(route('admin.pesanan.kerjakan', $pesanan))->assertOk();
        $this->actingAs($admin)->patchJson(route('admin.pesanan.kerjakan', $pesanan))->assertUnprocessable();
        $this->assertSame(1, $pesanan->riwayatStatus()->where('status', Pesanan::STATUS_DIKERJAKAN)->count());
        $this->assertSame(1, $pesanan->notifikasi()->where('judul', 'Servis Sedang Dikerjakan')->count());
        $this->actingAs($admin)->patchJson(route('admin.pesanan.selesai', $pesanan), $this->tesAkhir())->assertOk();
        $this->actingAs($admin)->patchJson(route('admin.pesanan.selesai', $pesanan), $this->tesAkhir())->assertUnprocessable();
        $this->assertSame(1, $pesanan->riwayatStatus()->where('status', Pesanan::STATUS_SIAP_DICEK)->where('jenis_peristiwa', 'status_changed')->count());
        $this->assertSame(1, $pesanan->notifikasi()->where('judul', 'Mobil Siap Dicek')->count());
    }

    public function test_pesan_alasan_cek_bermasalah_sama_di_api_dan_admin(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 1212 ZZ');
        $pesanan = $this->pesanan($pelanggan, $mobil, status: Pesanan::STATUS_SIAP_DICEK);
        foreach ([[$pelanggan->user, "/api/v1/pesanan/{$pesanan->id_pesanan}/cek-bermasalah", 'data.errors.alasan.0'], [$admin, route('admin.pesanan.cek-bermasalah', $pesanan), 'errors.alasan.0']] as [$user, $url, $path]) {
            $this->actingAs($user)->postJson($url, [])->assertUnprocessable()
                ->assertJsonPath($path, 'Tulis apa yang masih bermasalah.');
            $this->actingAs($user)->postJson($url, ['alasan' => 'Rem rusak'])->assertUnprocessable()
                ->assertJsonPath($path, 'Alasan minimal 10 karakter.');
        }
        $pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->actingAs($pelanggan->user)->postJson("/api/v1/pesanan/{$pesanan->id_pesanan}/cek-oke")
            ->assertUnprocessable()->assertJsonPath('data.kode', 'STATUS_TIDAK_SESUAI')
            ->assertJsonPath('message', 'Pesanan belum siap dicek. Tunggu informasi dari bengkel.');
    }

    /** Selesai butuh tagihan: minimal satu jasa atau sparepart yang disetujui; sparepart saja cukup. */
    public function test_pesanan_tanpa_jasa_maupun_sparepart_disetujui_tidak_dapat_diselesaikan(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 2020 SS');
        $dikerjakan = $this->pesanan($pelanggan, $mobil, status: Pesanan::STATUS_DIKERJAKAN);
        $aki = Sparepart::create(['nama' => 'Aki 12V 45Ah', 'satuan' => 'unit', 'harga' => 850000, 'stok' => 5, 'stok_minimal' => 1]);
        $barisAki = fn (string $status): array => [
            'id_sparepart' => $aki->id_sparepart, 'jumlah' => 1, 'harga' => 850000, 'subtotal' => 850000,
            'status_persetujuan' => $status,
        ];

        $this->actingAs($admin)->patchJson(route('admin.pesanan.selesai', $dikerjakan))->assertStatus(422);

        $dikerjakan->detailSparepart()->create($barisAki(DetailSparepart::PERSETUJUAN_DITOLAK));
        $this->actingAs($admin)->patchJson(route('admin.pesanan.selesai', $dikerjakan))->assertStatus(422);
        $this->assertSame(Pesanan::STATUS_DIKERJAKAN, $dikerjakan->fresh()->status);

        $dikerjakan->detailSparepart()->create($barisAki(DetailSparepart::PERSETUJUAN_DISETUJUI));
        $this->actingAs($admin)->patchJson(route('admin.pesanan.selesai', $dikerjakan), $this->tesAkhir())->assertOk();
        $this->assertSame('siap_dicek', $dikerjakan->fresh()->status);

        $this->actingAs($pelanggan->user)->postJson("/api/v1/pesanan/{$dikerjakan->id_pesanan}/cek-bermasalah", [
            'alasan' => 'Rem masih berbunyi',
        ])->assertOk()->assertJsonPath('data.status', 'dikerjakan')->assertJsonPath('data.servis_ulang', 1);
        $this->actingAs($admin)->patchJson(route('admin.pesanan.selesai', $dikerjakan), $this->tesAkhir())->assertOk();
        $this->actingAs($pelanggan->user)->postJson("/api/v1/pesanan/{$dikerjakan->id_pesanan}/cek-oke")
            ->assertOk()->assertJsonPath('data.status', 'selesai');
    }

    public function test_biaya_inap_bertambah_setiap_putaran_tanpa_menghitung_servis_ulang(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 3434 ZZ');
        $pesanan = $this->pesanan($pelanggan, $mobil, status: Pesanan::STATUS_SIAP_DICEK);
        $layanan = $this->layanan('Servis Rem', 100000);
        $pesanan->detailLayanan()->create(['id_layanan' => $layanan->id_layanan, 'jumlah' => 1, 'harga_jasa' => 100000, 'subtotal' => 100000]);
        $pesanan->update(['siap_dicek_at' => now()->subDays(4)]);
        $this->artisan('pesanan:biaya-inap')->assertSuccessful();
        $this->assertSame(1, $pesanan->fresh()->hari_inap);
        $this->actingAs($pelanggan->user)->postJson("/api/v1/pesanan/{$pesanan->id_pesanan}/cek-bermasalah", ['alasan' => 'Rem masih berbunyi'])->assertOk();
        $this->travel(10)->days();
        $this->artisan('pesanan:biaya-inap')->assertSuccessful();
        $this->assertSame(1, $pesanan->fresh()->hari_inap);
        $this->actingAs($admin)->patchJson(route('admin.pesanan.selesai', $pesanan), $this->tesAkhir())->assertOk();
        $this->travel(5)->days();
        $this->artisan('pesanan:biaya-inap')->assertSuccessful();
        $this->assertSame(3, $pesanan->fresh()->hari_inap);
        $this->assertEquals(150000, $pesanan->fresh()->denda_inap);
        $this->actingAs($pelanggan->user)->postJson("/api/v1/pesanan/{$pesanan->id_pesanan}/cek-oke")->assertOk();
        $this->travel(3)->days();
        $this->artisan('pesanan:biaya-inap')->assertSuccessful();
        $this->assertSame(3, $pesanan->fresh()->hari_inap);
    }

    public function test_lima_hari_siap_dicek_dikenakan_dua_hari_biaya_inap(): void
    {
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 3030 ZZ');
        $pesanan = $this->pesanan($pelanggan, $mobil, status: Pesanan::STATUS_SIAP_DICEK);
        $pesanan->update(['siap_dicek_at' => now()->subDays(5)]);

        $this->artisan('pesanan:biaya-inap')->assertSuccessful();
        $this->artisan('pesanan:biaya-inap')->assertSuccessful();
        $this->assertSame(2, $pesanan->fresh()->hari_inap);
        $this->assertEquals(100000, $pesanan->fresh()->denda_inap);
        $this->assertEquals(100000, $pesanan->fresh()->total_biaya);
        $this->actingAs($pelanggan->user)->getJson("/api/v1/pesanan/{$pesanan->id_pesanan}/nota")
            ->assertOk()->assertJsonPath('data.hari_inap', 2)->assertJsonPath('data.denda_inap', 100000);
    }

    public function test_pengingat_ambil_dan_denda_berhenti_setelah_mobil_oke(): void
    {
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 4040 ZZ');
        $pesanan = $this->pesanan($pelanggan, $mobil, status: Pesanan::STATUS_SIAP_DICEK);
        $pesanan->update(['siap_dicek_at' => now()]);

        $this->travel(1)->days();
        $this->artisan('pesanan:biaya-inap')->assertSuccessful();
        $this->artisan('pesanan:biaya-inap')->assertSuccessful();
        $this->assertSame(1, $pesanan->notifikasi()->where('judul', 'Pengingat Ambil Mobil')->count());
        $this->assertSame('Mobil N 4040 ZZ belum diambil 1 hari, biaya penitipan Rp 0.', $pesanan->notifikasi()->where('judul', 'Pengingat Ambil Mobil')->value('pesan'));
        $this->travel(1)->days();
        $this->artisan('pesanan:biaya-inap')->assertSuccessful();
        $this->assertSame(2, $pesanan->notifikasi()->where('judul', 'Pengingat Ambil Mobil')->count());
        $this->travel(3)->days();
        $this->actingAs($pelanggan->user)->postJson("/api/v1/pesanan/{$pesanan->id_pesanan}/cek-oke")->assertOk();
        $this->assertSame(2, $pesanan->fresh()->hari_inap);
        $this->assertSame(1, $pesanan->notifikasi()->where('judul', 'Biaya Penitipan Berjalan')->count());
        $this->assertSame('Mobil N 4040 ZZ belum diambil 5 hari, biaya penitipan Rp 100.000.', $pesanan->notifikasi()->where('judul', 'Biaya Penitipan Berjalan')->value('pesan'));
        $this->travel(3)->days();
        $this->artisan('pesanan:biaya-inap')->assertSuccessful();
        $this->assertSame(2, $pesanan->fresh()->hari_inap);
    }

    /** Sidebar filter status di halaman detail dan buat pesanan menghitung pesanan sebenarnya, bukan 0. */
    public function test_sidebar_detail_dan_buat_pesanan_menampilkan_jumlah_per_status(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 1919 RR');
        [, $mobilLain] = $this->pelangganDenganMobil('N 2020 SS');
        $dikerjakan = $this->pesanan($pelanggan, $mobil, status: Pesanan::STATUS_DIKERJAKAN);
        $this->pesanan($pelanggan, $mobilLain, status: Pesanan::STATUS_DIKERJAKAN);

        $jumlahDikerjakan = '/status=dikerjakan"[^>]*>.*?<span class="font-bold text-slate-500 shrink-0">2<\/span>/s';

        foreach ([route('admin.pesanan.show', $dikerjakan), route('admin.pesanan.create')] as $url) {
            $this->assertMatchesRegularExpression(
                $jumlahDikerjakan,
                $this->actingAs($admin)->get($url)->assertOk()->getContent(),
            );
        }
    }

    public function test_jumlah_layanan_lebih_dari_satu_ditolak(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 1717 PP');
        $payload = $this->payload($pelanggan, $mobil);
        $payload['detail_layanan'][0]['jumlah'] = 2;

        $this->actingAs($admin)
            ->postJson(route('admin.pesanan.store'), $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['detail_layanan.0.jumlah']);

        $this->assertSame(0, Pesanan::count());
    }

    public function test_mobil_milik_pelanggan_lain_ditolak(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan] = $this->pelangganDenganMobil('N 3333 CC');
        [, $mobilOrangLain] = $this->pelangganDenganMobil('N 4444 DD');

        $this->actingAs($admin)
            ->postJson(route('admin.pesanan.store'), $this->payload($pelanggan, $mobilOrangLain))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Mobil tidak terdaftar atas nama pelanggan ini.');

        $this->assertSame(0, Pesanan::count());
    }

    public function test_slot_penuh_ditolak_tanpa_membuat_pesanan(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 5555 EE');
        $slot = $this->slot('2026-09-29', '08:00', kapasitas: 1, terisi: 1);

        $this->actingAs($admin)
            ->postJson(route('admin.pesanan.store'), $this->payload($pelanggan, $mobil, $slot->id_slot))
            ->assertStatus(422);

        $this->assertSame(0, Pesanan::count());
        $this->assertSame(1, $slot->fresh()->terisi);
    }

    public function test_pemilik_hanya_membaca_dan_tidak_dapat_membuat_atau_mengubah(): void
    {
        $pemilik = User::factory()->pemilik()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 6666 FF');
        $pesanan = $this->pesanan($pelanggan, $mobil);

        $this->actingAs($pemilik)->get(route('admin.pesanan.index'))
            ->assertOk()
            ->assertDontSee(route('admin.pesanan.create'));
        $this->actingAs($pemilik)->get(route('admin.pesanan.show', $pesanan))
            ->assertOk()
            ->assertDontSee(route('admin.pesanan.edit', $pesanan));
        $this->actingAs($pemilik)->get(route('admin.pesanan.create'))->assertForbidden();
        $this->actingAs($pemilik)->get(route('admin.pesanan.edit', $pesanan))->assertForbidden();
        $this->actingAs($pemilik)
            ->postJson(route('admin.pesanan.store'), $this->payload($pelanggan, $mobil))
            ->assertForbidden();
        $this->actingAs($pemilik)
            ->putJson(route('admin.pesanan.update', $pesanan), $this->payload($pelanggan, $mobil))
            ->assertForbidden();

        $this->assertSame(1, Pesanan::count());
    }

    public function test_admin_membuka_halaman_buat_dan_ubah(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 7777 GG');
        $pesanan = $this->pesanan($pelanggan, $mobil);

        $this->actingAs($admin)->get(route('admin.pesanan.index'))
            ->assertOk()
            ->assertSee(route('admin.pesanan.create'));
        $this->actingAs($admin)->get(route('admin.pesanan.create'))
            ->assertOk()
            ->assertSee('N 7777 GG');
        $this->actingAs($admin)->get(route('admin.pesanan.show', $pesanan))
            ->assertOk()
            ->assertSee(route('admin.pesanan.edit', $pesanan));
        $this->actingAs($admin)->get(route('admin.pesanan.edit', $pesanan))
            ->assertOk()
            ->assertSee($pesanan->kode_pesanan);
    }

    public function test_ubah_pesanan_memindahkan_kuota_dan_mempertahankan_tarif_lama(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 8888 HH');
        $mobilKedua = $pelanggan->mobil()->create([
            'plat_nomor' => 'N 8889 HH', 'merk' => 'Honda', 'tipe' => 'Jazz', 'tahun' => 2019,
        ]);
        $oli = $this->layanan('Ganti Oli', 100000);
        $spooring = $this->layanan('Spooring', 200000);
        $slotLama = $this->slot('2026-09-29', '08:00', kapasitas: 2, terisi: 1);
        $slotBaru = $this->slot('2026-09-30', '10:00', kapasitas: 2);
        $pesanan = $this->pesanan($pelanggan, $mobil, $slotLama->id_slot);
        $pesanan->detailLayanan()->create([
            'id_layanan' => $oli->id_layanan, 'jumlah' => 1, 'harga_jasa' => 100000, 'subtotal' => 100000,
        ]);

        $oli->update(['harga_jasa' => 175000]);

        $this->actingAs($admin)
            ->putJson(route('admin.pesanan.update', $pesanan), [
                'id_mobil' => $mobilKedua->id_mobil,
                'id_slot' => $slotBaru->id_slot,
                'keluhan' => 'Setir menarik ke kiri',
                'detail_layanan' => [
                    ['id_layanan' => $oli->id_layanan, 'jumlah' => 1],
                    ['id_layanan' => $spooring->id_layanan, 'jumlah' => 1],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('redirect', route('admin.pesanan.show', $pesanan));

        $pesanan->refresh();

        $this->assertSame(0, $slotLama->fresh()->terisi);
        $this->assertSame(1, $slotBaru->fresh()->terisi);
        $this->assertSame($mobilKedua->id_mobil, $pesanan->id_mobil);
        $this->assertSame('Setir menarik ke kiri', $pesanan->keluhan);
        $this->assertEquals(100000, (float) $pesanan->detailLayanan()->where('id_layanan', $oli->id_layanan)->value('harga_jasa'));
        $this->assertEquals(300000, (float) $pesanan->total_biaya);
        $this->assertDatabaseHas('tb_riwayat_status', [
            'id_pesanan' => $pesanan->id_pesanan,
            'jenis_peristiwa' => RiwayatStatus::PERISTIWA_PESANAN_DIUBAH,
            'diubah_oleh' => $admin->id_user,
        ]);
    }

    public function test_ubah_ke_walk_in_mengembalikan_kuota_slot(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 9999 II');
        $slot = $this->slot('2026-09-29', '08:00', kapasitas: 2, terisi: 1);
        $pesanan = $this->pesanan($pelanggan, $mobil, $slot->id_slot);

        $this->actingAs($admin)
            ->putJson(route('admin.pesanan.update', $pesanan), $this->payload($pelanggan, $mobil))
            ->assertOk();

        $this->assertNull($pesanan->fresh()->id_slot);
        $this->assertSame(0, $slot->fresh()->terisi);
    }

    public function test_admin_tidak_dapat_membuat_atau_memindah_ke_mobil_yang_sedang_dipesan(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobilSibuk] = $this->pelangganDenganMobil('N 1515 NN');
        $mobilBebas = $pelanggan->mobil()->create([
            'plat_nomor' => 'N 1516 NN', 'merk' => 'Honda', 'tipe' => 'Brio', 'tahun' => 2020,
        ]);
        $this->pesanan($pelanggan, $mobilSibuk, status: Pesanan::STATUS_DIKERJAKAN);
        $pesananLain = $this->pesanan($pelanggan, $mobilBebas);

        $this->actingAs($admin)
            ->postJson(route('admin.pesanan.store'), $this->payload($pelanggan, $mobilSibuk))
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'MOBIL_SEDANG_DIPESAN');

        $this->actingAs($admin)
            ->putJson(route('admin.pesanan.update', $pesananLain), $this->payload($pelanggan, $mobilSibuk))
            ->assertStatus(422);

        // Menyimpan ulang pesanan dengan mobilnya sendiri tetap boleh.
        $this->actingAs($admin)
            ->putJson(route('admin.pesanan.update', $pesananLain), $this->payload($pelanggan, $mobilBebas))
            ->assertOk();

        $this->assertSame(2, Pesanan::count());
        $this->assertSame($mobilBebas->id_mobil, $pesananLain->fresh()->id_mobil);
    }

    public function test_pesanan_yang_sudah_dikerjakan_tidak_dapat_diubah(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 1010 JJ');
        $pesanan = $this->pesanan($pelanggan, $mobil, status: Pesanan::STATUS_DIKERJAKAN);

        $this->actingAs($admin)
            ->putJson(route('admin.pesanan.update', $pesanan), $this->payload($pelanggan, $mobil))
            ->assertStatus(422);

        $this->assertSame('Keluhan awal', $pesanan->fresh()->keluhan);
        $this->actingAs($admin)
            ->get(route('admin.pesanan.edit', $pesanan))
            ->assertRedirect(route('admin.pesanan.show', $pesanan));
        $this->actingAs($admin)
            ->get(route('admin.pesanan.show', $pesanan))
            ->assertDontSee(route('admin.pesanan.edit', $pesanan));
    }

    public function test_admin_menghapus_pesanan_web_menunggu_dan_kuota_kembali(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 1212 KK');
        $slot = $this->slot('2026-09-29', '08:00', kapasitas: 2);

        $this->actingAs($admin)
            ->postJson(route('admin.pesanan.store'), $this->payload($pelanggan, $mobil, $slot->id_slot))
            ->assertCreated();
        $pesanan = Pesanan::sole();
        $this->assertSame(1, $slot->fresh()->terisi);

        $this->actingAs($admin)
            ->get(route('admin.pesanan.show', $pesanan))
            ->assertSee('btn-hapus-pesanan');

        $this->actingAs($admin)
            ->deleteJson(route('admin.pesanan.destroy', $pesanan))
            ->assertOk()
            ->assertJsonPath('redirect', route('admin.pesanan.index'));

        $this->assertSame(0, Pesanan::count());
        $this->assertSame(0, $slot->fresh()->terisi);
        $this->assertDatabaseMissing('tb_detail_layanan', ['id_pesanan' => $pesanan->id_pesanan]);
        $this->assertDatabaseMissing('tb_riwayat_status', ['id_pesanan' => $pesanan->id_pesanan]);
        $this->assertDatabaseMissing('tb_notifikasi', ['id_pesanan' => $pesanan->id_pesanan]);
    }

    public function test_pesanan_mobile_atau_yang_sudah_diproses_tidak_dapat_dihapus(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 1313 LL');
        $slot = $this->slot('2026-09-29', '08:00', kapasitas: 2, terisi: 1);
        $dariMobile = $this->pesanan($pelanggan, $mobil, $slot->id_slot);
        $webDiterima = $this->pesanan($pelanggan, $mobil, status: Pesanan::STATUS_DITERIMA);
        $webDiterima->update(['kanal_pesan' => Pesanan::KANAL_WEB]);

        foreach ([$dariMobile, $webDiterima] as $pesanan) {
            $this->actingAs($admin)
                ->deleteJson(route('admin.pesanan.destroy', $pesanan))
                ->assertStatus(422);
            $this->actingAs($admin)
                ->get(route('admin.pesanan.show', $pesanan))
                ->assertDontSee('btn-hapus-pesanan');
        }

        $this->assertSame(2, Pesanan::count());
        $this->assertSame(1, $slot->fresh()->terisi);
    }

    public function test_pemilik_tidak_dapat_menghapus_pesanan(): void
    {
        $pemilik = User::factory()->pemilik()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 1414 MM');
        $pesanan = $this->pesanan($pelanggan, $mobil);
        $pesanan->update(['kanal_pesan' => Pesanan::KANAL_WEB]);

        $this->actingAs($pemilik)
            ->deleteJson(route('admin.pesanan.destroy', $pesanan))
            ->assertForbidden();
        $this->actingAs($pemilik)
            ->get(route('admin.pesanan.show', $pesanan))
            ->assertDontSee('btn-hapus-pesanan');

        $this->assertSame(1, Pesanan::count());
    }

    /**
     * @return array{0: Pelanggan, 1: Mobil}
     */
    private function pelangganDenganMobil(string $plat): array
    {
        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = $pelanggan->mobil()->create([
            'plat_nomor' => $plat, 'merk' => 'Toyota', 'tipe' => 'Avanza', 'tahun' => 2018,
        ]);

        return [$pelanggan, $mobil];
    }

    private function layanan(string $nama, int $harga): JenisLayanan
    {
        return JenisLayanan::create([
            'nama_layanan' => $nama,
            'kategori' => 'Perawatan',
            'harga_jasa' => $harga,
            'estimasi_menit' => 60,
            'aktif' => true,
        ]);
    }

    private function slot(string $tanggal, string $jamMulai, int $kapasitas, int $terisi = 0): SlotJadwal
    {
        return SlotJadwal::create([
            'tanggal' => $tanggal,
            'jam_mulai' => $jamMulai,
            'jam_selesai' => Carbon::parse($jamMulai)->addHours(2)->format('H:i'),
            'kapasitas' => $kapasitas,
            'terisi' => $terisi,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);
    }

    private function pesanan(
        Pelanggan $pelanggan,
        Mobil $mobil,
        ?int $idSlot = null,
        string $status = Pesanan::STATUS_MENUNGGU,
    ): Pesanan {
        return Pesanan::create([
            'kode_pesanan' => 'PMM-20260927-'.str_pad((string) (Pesanan::count() + 1), 3, '0', STR_PAD_LEFT),
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'id_slot' => $idSlot,
            'keluhan' => 'Keluhan awal',
            'status' => $status,
            'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0,
            'waktu_pesan' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Pelanggan $pelanggan, Mobil $mobil, ?int $idSlot = null): array
    {
        $layanan = JenisLayanan::first() ?? $this->layanan('Servis Berkala', 250000);

        return [
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'id_slot' => $idSlot,
            'keluhan' => 'Rem berdecit',
            'detail_layanan' => [['id_layanan' => $layanan->id_layanan, 'jumlah' => 1]],
        ];
    }
}
