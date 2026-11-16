<?php

namespace Tests\Feature\Admin;

use App\Models\DetailLayanan;
use App\Models\JenisLayanan;
use App\Models\MetodeBayar;
use App\Models\Mobil;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\RiwayatStatus;
use App\Models\User;
use App\Support\PelacakPesanan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pelacak lima langkah di detail pesanan web: dipesan, diterima, dikerjakan, selesai, lunas.
 */
class PelacakPesananTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Pesanan $pesanan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->id_pelanggan, 'plat_nomor' => 'N 1234 AB', 'merk' => 'Toyota', 'tipe' => 'Avanza', 'tahun' => 2018,
        ]);
        $this->pesanan = Pesanan::create([
            'kode_pesanan' => 'PMM-20261114-001', 'id_pelanggan' => $pelanggan->id_pelanggan, 'id_mobil' => $mobil->id_mobil,
            'keluhan' => 'Rem bunyi saat berhenti.', 'status' => Pesanan::STATUS_MENUNGGU, 'total_biaya' => 0, 'waktu_pesan' => now(),
        ]);
    }

    /** @param  list<array{0: string, 1: string}>  $langkah  [status, waktu UTC] */
    private function jalani(array $langkah, ?string $keterangan = null): void
    {
        foreach ($langkah as [$status, $waktu]) {
            RiwayatStatus::create([
                'id_pesanan' => $this->pesanan->id_pesanan, 'status' => $status,
                'jenis_peristiwa' => RiwayatStatus::PERISTIWA_STATUS, 'keterangan' => $keterangan ?? "Status $status",
                'diubah_oleh' => $this->admin->id_user, 'waktu' => Carbon::parse($waktu, 'UTC'),
            ]);
            $this->pesanan->update(['status' => $status]);
        }
    }

    /** @return list<string> */
    private function keadaan(): array
    {
        return array_column(PelacakPesanan::susun($this->pesanan->fresh())['langkah'], 'keadaan');
    }

    public function test_dikerjakan_dengan_jasa_menunggu_meminta_persetujuan(): void
    {
        $this->jalani([['menunggu', '2026-11-12 06:27'], ['diterima', '2026-11-12 06:30'], ['dikerjakan', '2026-11-14 01:30']]);
        RiwayatStatus::create([
            'id_pesanan' => $this->pesanan->id_pesanan, 'status' => 'diterima', 'jenis_peristiwa' => RiwayatStatus::PERISTIWA_DEADLINE_SET,
            'keterangan' => 'Deadline', 'diubah_oleh' => $this->admin->id_user, 'waktu' => Carbon::parse('2026-11-12 09:00', 'UTC'),
        ]);
        $spooring = JenisLayanan::create(['nama_layanan' => 'Balancing & Spooring', 'kategori' => 'kaki-kaki', 'harga_jasa' => 250000, 'estimasi_menit' => 75, 'aktif' => true]);
        $this->pesanan->detailLayanan()->create([
            'id_layanan' => $spooring->id_layanan, 'jumlah' => 1, 'harga_jasa' => 250000, 'subtotal' => 250000,
            'status_persetujuan' => DetailLayanan::PERSETUJUAN_MENUNGGU, 'batas_jawab_at' => Carbon::parse('2026-11-14 03:30', 'UTC'),
        ]);

        $pelacak = PelacakPesanan::susun($this->pesanan->fresh());

        $this->assertSame(['selesai', 'selesai', 'sekarang', 'belum', 'belum', 'belum'], array_column($pelacak['langkah'], 'keadaan'));
        $this->assertSame('12 Nov, 13:30', $pelacak['langkah'][1]['waktu']);
        $this->assertSame('Menunggu persetujuan pelanggan: Balancing & Spooring, batas jawab 10:30 WIB.', $pelacak['keterangan']);
        $this->assertSame('menunggu', $pelacak['nada']);
    }

    public function test_ditolak_berhenti_di_langkah_dua_dengan_alasan(): void
    {
        $this->jalani([['menunggu', '2026-11-12 06:27']]);
        $this->jalani([['ditolak', '2026-11-12 06:40']], 'Jadwal bengkel penuh.');

        $pelacak = PelacakPesanan::susun($this->pesanan->fresh());

        $this->assertSame(['selesai', 'berhenti', 'belum', 'belum', 'belum', 'belum'], array_column($pelacak['langkah'], 'keadaan'));
        $this->assertSame('Ditolak', $pelacak['langkah'][1]['label']);
        $this->assertSame('Jadwal bengkel penuh.', $pelacak['keterangan']);
        $this->assertSame('gagal', $pelacak['nada']);
    }

    public function test_tidak_datang_setelah_diterima_berhenti_di_langkah_tiga(): void
    {
        $this->jalani([['menunggu', '2026-11-12 06:27'], ['diterima', '2026-11-12 06:30'], ['dibatalkan', '2026-11-14 01:50']]);

        $this->assertSame(['selesai', 'selesai', 'berhenti', 'belum', 'belum', 'belum'], $this->keadaan());
    }

    public function test_selesai_belum_dibayar_lalu_lunas(): void
    {
        $this->jalani([['menunggu', '2026-11-12 06:27'], ['diterima', '2026-11-12 06:30'], ['dikerjakan', '2026-11-14 01:30'], ['selesai', '2026-11-14 03:05']]);

        $this->assertSame(['selesai', 'selesai', 'selesai', 'selesai', 'sekarang', 'belum'], $this->keadaan());

        $tunai = MetodeBayar::create(['nama_metode' => 'Tunai di Bengkel', 'jenis' => 'tunai', 'aktif' => true]);
        Pembayaran::create([
            'id_pesanan' => $this->pesanan->id_pesanan, 'id_metode' => $tunai->id_metode, 'jumlah' => 425000,
            'status_bayar' => Pembayaran::STATUS_LUNAS, 'waktu_bayar' => Carbon::parse('2026-11-14 03:35', 'UTC'),
            'diverifikasi_oleh' => $this->admin->id_user,
        ]);

        $pelacak = PelacakPesanan::susun($this->pesanan->fresh());
        $this->assertSame(['selesai', 'selesai', 'selesai', 'selesai', 'selesai', 'selesai'], array_column($pelacak['langkah'], 'keadaan'));
        $this->assertSame('14 Nov, 10:35', $pelacak['langkah'][5]['waktu']);
        $this->assertSame('berhasil', $pelacak['nada']);
    }

    public function test_detail_pesanan_menampilkan_pelacak(): void
    {
        $this->jalani([['menunggu', '2026-11-12 06:27'], ['diterima', '2026-11-12 06:30'], ['dikerjakan', '2026-11-14 01:30']]);

        $this->actingAs($this->admin)->get(route('admin.pesanan.show', $this->pesanan))
            ->assertOk()
            ->assertSee('aria-label="Langkah 3 dari 6: Dikerjakan"', false)
            ->assertSee('Sedang dikerjakan.');
    }
}
