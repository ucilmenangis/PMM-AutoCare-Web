<?php

namespace Tests\Feature\Admin;

use App\Models\JenisLayanan;
use App\Models\Mekanik;
use App\Models\Mobil;
use App\Models\Pelanggan;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Satu mobil dikerjakan 1 sampai 3 mekanik (1 penanggung jawab, maksimal 2 pembantu).
 * Satu mekanik tidak boleh memegang dua mobil di slot yang sama, atau dua mobil yang sedang dikerjakan.
 */
class MekanikPenugasanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Pelanggan $pelanggan;

    private Mekanik $andi;

    private Mekanik $budi;

    private Mekanik $citra;

    private Mekanik $dodi;

    private SlotJadwal $slot;

    private int $nomor = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $this->andi = $this->mekanik('Andi Wijaya');
        $this->budi = $this->mekanik('Budi Santoso');
        $this->citra = $this->mekanik('Citra Lestari');
        $this->dodi = $this->mekanik('Dodi Pratama');
        $this->slot = $this->slotBesok('09:00', '11:00');
    }

    private function mekanik(string $nama): Mekanik
    {
        return Mekanik::create(['nama' => $nama, 'aktif' => true]);
    }

    private function slotBesok(string $mulai, string $selesai): SlotJadwal
    {
        return SlotJadwal::create([
            'tanggal' => today()->addDay()->toDateString(),
            'jam_mulai' => $mulai,
            'jam_selesai' => $selesai,
            'kapasitas' => 4,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);
    }

    /**
     * @param  array<int, Mekanik>  $tim  mekanik pertama jadi penanggung jawab
     */
    private function pesanan(string $status, ?int $idSlot, array $tim = []): Pesanan
    {
        $this->nomor++;
        $mobil = Mobil::create([
            'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'plat_nomor' => "N {$this->nomor}000 AB",
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2018,
        ]);
        $pesanan = Pesanan::create([
            'kode_pesanan' => sprintf('PMM-20261101-%03d', $this->nomor),
            'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'id_slot' => $idSlot,
            'keluhan' => 'Mesin bergetar saat idling',
            'status' => $status,
            'datang_at' => $status === Pesanan::STATUS_MENUNGGU ? null : now(),
            'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0,
            'waktu_pesan' => now(),
        ]);
        $layanan = JenisLayanan::firstOrCreate(
            ['nama_layanan' => 'Ganti Oli Mesin'],
            ['harga_jasa' => 150000, 'estimasi_menit' => 45],
        );
        $pesanan->detailLayanan()->create([
            'id_layanan' => $layanan->id_layanan, 'jumlah' => 1, 'harga_jasa' => 150000, 'subtotal' => 150000,
        ]);

        foreach ($tim as $urutan => $mekanik) {
            $pesanan->pengerjaan()->create([
                'id_mekanik' => $mekanik->id_mekanik,
                'peran' => $urutan === 0 ? Pengerjaan::PERAN_PENANGGUNG_JAWAB : Pengerjaan::PERAN_PEMBANTU,
                'dicatat_oleh' => $this->admin->id_user,
                'waktu_mulai' => $status === Pesanan::STATUS_DIKERJAKAN ? now() : null,
            ]);
        }

        return $pesanan;
    }

    /**
     * @param  array<int, Mekanik>  $pembantu
     */
    private function terima(Pesanan $pesanan, Mekanik $penanggungJawab, array $pembantu = []): TestResponse
    {
        return $this->actingAs($this->admin)->postJson("/admin/pesanan/{$pesanan->id_pesanan}/terima", [
            'id_mekanik' => $penanggungJawab->id_mekanik,
            'id_mekanik_pembantu' => array_map(fn (Mekanik $m) => $m->id_mekanik, $pembantu),
        ]);
    }

    public function test_terima_dengan_penanggung_jawab_dan_dua_pembantu(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_MENUNGGU, $this->slot->id_slot);

        $this->terima($pesanan, $this->andi, [$this->budi, $this->citra])->assertOk();

        $peran = $pesanan->pengerjaan()->pluck('peran', 'id_mekanik')->all();
        $this->assertSame([
            $this->andi->id_mekanik => Pengerjaan::PERAN_PENANGGUNG_JAWAB,
            $this->budi->id_mekanik => Pengerjaan::PERAN_PEMBANTU,
            $this->citra->id_mekanik => Pengerjaan::PERAN_PEMBANTU,
        ], $peran);
    }

    public function test_lebih_dari_tiga_mekanik_ditolak(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_MENUNGGU, $this->slot->id_slot);

        $this->terima($pesanan, $this->andi, [$this->budi, $this->citra, $this->dodi])
            ->assertStatus(422)
            ->assertJsonValidationErrors('id_mekanik_pembantu');

        $this->assertSame(Pesanan::STATUS_MENUNGGU, $pesanan->fresh()->status);
        $this->assertSame(0, $pesanan->pengerjaan()->count());
    }

    public function test_pembantu_tidak_boleh_sama_dengan_penanggung_jawab(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_MENUNGGU, $this->slot->id_slot);

        $this->terima($pesanan, $this->andi, [$this->andi])
            ->assertStatus(422)
            ->assertJsonValidationErrors('id_mekanik_pembantu.0');
    }

    public function test_mekanik_yang_dipakai_mobil_lain_di_slot_sama_ditolak(): void
    {
        $this->pesanan(Pesanan::STATUS_DITERIMA, $this->slot->id_slot, [$this->andi, $this->budi]);
        $baru = $this->pesanan(Pesanan::STATUS_MENUNGGU, $this->slot->id_slot);

        $this->terima($baru, $this->citra, [$this->budi])
            ->assertStatus(422)
            ->assertJsonPath('errors.id_mekanik.0', fn (string $pesan) => str_contains($pesan, 'Budi Santoso'));

        $this->assertSame(Pesanan::STATUS_MENUNGGU, $baru->fresh()->status);
    }

    public function test_mekanik_boleh_dipakai_di_slot_lain(): void
    {
        $this->pesanan(Pesanan::STATUS_DITERIMA, $this->slot->id_slot, [$this->andi]);
        $baru = $this->pesanan(Pesanan::STATUS_MENUNGGU, $this->slotBesok('13:00', '15:00')->id_slot);

        $this->terima($baru, $this->andi)->assertOk();
    }

    public function test_mekanik_yang_sedang_mengerjakan_mobil_lain_tetap_bisa_dijadwalkan_di_slot_lain(): void
    {
        $this->pesanan(Pesanan::STATUS_DIKERJAKAN, $this->slot->id_slot, [$this->andi]);
        $besokSore = $this->pesanan(Pesanan::STATUS_MENUNGGU, $this->slotBesok('15:30', '17:30')->id_slot);

        $this->terima($besokSore, $this->andi)->assertOk();
    }

    public function test_walk_in_ditolak_bila_mekanik_sedang_mengerjakan_mobil_lain(): void
    {
        $this->pesanan(Pesanan::STATUS_DIKERJAKAN, $this->slot->id_slot, [$this->andi]);
        $walkIn = $this->pesanan(Pesanan::STATUS_MENUNGGU, null);

        $this->terima($walkIn, $this->andi)->assertStatus(422)->assertJsonValidationErrors('id_mekanik');
        $this->terima($walkIn, $this->budi)->assertOk();
    }

    public function test_mulai_kerjakan_ditolak_bila_anggota_tim_masih_mengerjakan_mobil_lain(): void
    {
        $this->pesanan(Pesanan::STATUS_DIKERJAKAN, $this->slot->id_slot, [$this->budi]);
        $berikut = $this->pesanan(Pesanan::STATUS_DITERIMA, $this->slotBesok('13:00', '15:00')->id_slot, [$this->andi, $this->budi]);

        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.kerjakan', $berikut))
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $pesan) => str_contains($pesan, 'Budi Santoso'));

        $this->assertSame(Pesanan::STATUS_DITERIMA, $berikut->fresh()->status);
    }

    public function test_pesan_bentrok_penanggung_jawab_tidak_menyarankan_lepas(): void
    {
        $this->pesanan(Pesanan::STATUS_DIKERJAKAN, $this->slot->id_slot, [$this->andi]);
        $berikut = $this->pesanan(Pesanan::STATUS_DITERIMA, $this->slotBesok('13:00', '15:00')->id_slot, [$this->andi, $this->budi]);

        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.kerjakan', $berikut))
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $pesan) => str_contains($pesan, 'penanggung jawab') && ! str_contains($pesan, 'lepas'));
    }

    public function test_tambah_pembantu_saat_dikerjakan(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_DIKERJAKAN, $this->slot->id_slot, [$this->andi]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.pesanan.mekanik.store', $pesanan), ['id_mekanik' => $this->budi->id_mekanik])
            ->assertOk();

        $tugas = $pesanan->pengerjaan()->where('id_mekanik', $this->budi->id_mekanik)->firstOrFail();
        $this->assertSame(Pengerjaan::PERAN_PEMBANTU, $tugas->peran);
        $this->assertNotNull($tugas->waktu_mulai);
    }

    public function test_tambah_pembantu_ditolak_bila_tim_sudah_tiga(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_DIKERJAKAN, $this->slot->id_slot, [$this->andi, $this->budi, $this->citra]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.pesanan.mekanik.store', $pesanan), ['id_mekanik' => $this->dodi->id_mekanik])
            ->assertStatus(422);

        $this->assertSame(3, $pesanan->pengerjaan()->count());
    }

    public function test_lepas_pembantu_saat_dikerjakan_menyimpan_riwayat_dan_membebaskan_mekanik(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_DIKERJAKAN, $this->slot->id_slot, [$this->andi, $this->budi]);
        $tugasBudi = $pesanan->pengerjaan()->where('id_mekanik', $this->budi->id_mekanik)->firstOrFail();

        $this->actingAs($this->admin)
            ->deleteJson(route('admin.pesanan.mekanik.destroy', [$pesanan, $tugasBudi->id_pengerjaan]))
            ->assertOk();

        $this->assertNotNull($tugasBudi->fresh()->dilepas_at);
        $this->assertSame(0, $this->budi->jumlahTugasBerjalan());

        $baru = $this->pesanan(Pesanan::STATUS_MENUNGGU, $this->slot->id_slot);
        $this->terima($baru, $this->budi)->assertOk();
    }

    public function test_penanggung_jawab_tidak_bisa_dilepas(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_DIKERJAKAN, $this->slot->id_slot, [$this->andi, $this->budi]);
        $tugasAndi = $pesanan->pengerjaan()->where('id_mekanik', $this->andi->id_mekanik)->firstOrFail();

        $this->actingAs($this->admin)
            ->deleteJson(route('admin.pesanan.mekanik.destroy', [$pesanan, $tugasAndi->id_pengerjaan]))
            ->assertStatus(422);

        $this->assertNull($tugasAndi->fresh()->dilepas_at);
    }

    public function test_tim_tidak_bisa_diubah_setelah_selesai_atau_oleh_pemilik(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_SELESAI, $this->slot->id_slot, [$this->andi]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.pesanan.mekanik.store', $pesanan), ['id_mekanik' => $this->budi->id_mekanik])
            ->assertStatus(422);

        $berjalan = $this->pesanan(Pesanan::STATUS_DIKERJAKAN, $this->slotBesok('13:00', '15:00')->id_slot, [$this->citra]);
        $this->actingAs(User::factory()->pemilik()->create())
            ->postJson(route('admin.pesanan.mekanik.store', $berjalan), ['id_mekanik' => $this->budi->id_mekanik])
            ->assertForbidden();
    }

    public function test_api_menampilkan_seluruh_tim_dengan_peran(): void
    {
        $this->andi->keahlian()->createMany([['keahlian' => 'mesin'], ['keahlian' => 'kelistrikan']]);
        $pesanan = $this->pesanan(Pesanan::STATUS_DIKERJAKAN, $this->slot->id_slot, [$this->andi, $this->budi]);

        // Aplikasi versi lama membaca `spesialis`: keahlian pertama, null bila belum ada.
        $this->actingAs($this->pelanggan->user)
            ->getJson("/api/v1/pesanan/{$pesanan->id_pesanan}")
            ->assertOk()
            ->assertJsonPath('data.penugasan.0.nama_mekanik', 'Andi Wijaya')
            ->assertJsonPath('data.penugasan.0.peran', Pengerjaan::PERAN_PENANGGUNG_JAWAB)
            ->assertJsonPath('data.penugasan.0.spesialis', 'mesin')
            ->assertJsonPath('data.penugasan.0.keahlian', ['mesin', 'kelistrikan'])
            ->assertJsonPath('data.penugasan.1.peran', Pengerjaan::PERAN_PEMBANTU)
            ->assertJsonPath('data.penugasan.1.spesialis', null)
            ->assertJsonPath('data.penugasan.1.keahlian', [])
            ->assertJsonPath('data.penugasan.1.dilepas', false);
    }

    private function gantiPenanggungJawab(Pesanan $pesanan, Mekanik $baru): TestResponse
    {
        return $this->actingAs($this->admin)
            ->putJson(route('admin.pesanan.mekanik.penanggung-jawab', $pesanan), ['id_mekanik' => $baru->id_mekanik]);
    }

    public function test_ganti_penanggung_jawab_dengan_mekanik_baru_menyimpan_riwayat_lama(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_DIKERJAKAN, $this->slot->id_slot, [$this->andi, $this->budi]);

        $this->gantiPenanggungJawab($pesanan, $this->citra)->assertOk();

        $andi = $pesanan->pengerjaan()->where('id_mekanik', $this->andi->id_mekanik)->firstOrFail();
        $citra = $pesanan->pengerjaan()->where('id_mekanik', $this->citra->id_mekanik)->firstOrFail();
        $this->assertNotNull($andi->dilepas_at);
        $this->assertSame(Pengerjaan::PERAN_PENANGGUNG_JAWAB, $citra->peran);
        $this->assertNotNull($citra->waktu_mulai);
        $this->assertSame(0, $this->andi->jumlahTugasBerjalan());
        $this->assertSame(2, $pesanan->pengerjaan()->aktif()->count());
        $this->assertDatabaseHas('tb_notifikasi', ['id_pesanan' => $pesanan->id_pesanan, 'judul' => 'Penanggung Jawab Diganti']);
    }

    public function test_ganti_penanggung_jawab_dengan_pembantu_menaikkan_perannya(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_DIKERJAKAN, $this->slot->id_slot, [$this->andi, $this->budi]);

        $this->gantiPenanggungJawab($pesanan, $this->budi)->assertOk();

        $aktif = $pesanan->pengerjaan()->aktif()->get();
        $this->assertCount(1, $aktif);
        $this->assertSame($this->budi->id_mekanik, $aktif->first()->id_mekanik);
        $this->assertSame(Pengerjaan::PERAN_PENANGGUNG_JAWAB, $aktif->first()->peran);
    }

    public function test_ganti_penanggung_jawab_sebelum_dikerjakan_menghapus_yang_lama(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_DITERIMA, $this->slot->id_slot, [$this->andi]);

        $this->gantiPenanggungJawab($pesanan, $this->budi)->assertOk();

        $this->assertSame([$this->budi->id_mekanik], $pesanan->pengerjaan()->pluck('id_mekanik')->all());
    }

    public function test_ganti_penanggung_jawab_ditolak_bila_mekanik_baru_bentrok_atau_sama(): void
    {
        $this->pesanan(Pesanan::STATUS_DITERIMA, $this->slot->id_slot, [$this->citra]);
        $pesanan = $this->pesanan(Pesanan::STATUS_DITERIMA, $this->slot->id_slot, [$this->andi]);

        $this->gantiPenanggungJawab($pesanan, $this->citra)->assertStatus(422)->assertJsonValidationErrors('id_mekanik');
        $this->gantiPenanggungJawab($pesanan, $this->andi)->assertStatus(422)->assertJsonValidationErrors('id_mekanik');

        $this->assertSame([$this->andi->id_mekanik], $pesanan->pengerjaan()->pluck('id_mekanik')->all());
    }

    public function test_penanggung_jawab_aktif_selalu_urutan_pertama_di_api(): void
    {
        $pesanan = $this->pesanan(Pesanan::STATUS_DIKERJAKAN, $this->slot->id_slot, [$this->andi, $this->budi]);
        $this->gantiPenanggungJawab($pesanan, $this->citra)->assertOk();

        $this->actingAs($this->pelanggan->user)
            ->getJson("/api/v1/pesanan/{$pesanan->id_pesanan}")
            ->assertJsonPath('data.penugasan.0.nama_mekanik', 'Citra Lestari')
            ->assertJsonPath('data.penugasan.0.peran', Pengerjaan::PERAN_PENANGGUNG_JAWAB)
            ->assertJsonPath('data.penugasan.2.nama_mekanik', 'Andi Wijaya')
            ->assertJsonPath('data.penugasan.2.dilepas', true);
    }
}
