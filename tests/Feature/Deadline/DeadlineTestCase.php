<?php

namespace Tests\Feature\Deadline;

use App\Models\DetailLayanan;
use App\Models\JadwalPesanan;
use App\Models\JenisLayanan;
use App\Models\Mekanik;
use App\Models\Mobil;
use App\Models\Pelanggan;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\User;
use App\Services\DeadlineService;
use App\Support\WaktuBisnis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kelas dasar untuk test fitur deadline servis.
 *
 * Menyiapkan pesanan berstatus `diterima` beserta layanan, mekanik, dan
 * token untuk ketiga role — sehingga tiap test hanya fokus pada skenario
 * yang diuji.
 */
abstract class DeadlineTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $pemilik;

    protected User $pelangganUser;

    protected Pelanggan $pelanggan;

    protected Pesanan $pesanan;

    protected string $tokenAdmin;

    protected string $tokenPemilik;

    protected string $tokenPelanggan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['email' => 'admin@pmm-auto.test']);
        $this->pemilik = User::factory()->pemilik()->create(['email' => 'pemilik@pmm-auto.test']);
        $this->pelangganUser = User::factory()->pelanggan()->create(['email' => 'budi@example.com']);
        $this->pelanggan = $this->pelangganUser->pelanggan;

        $mobil = Mobil::create([
            'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'plat_nomor' => 'N 1234 AB',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2018,
        ]);

        $slot = SlotJadwal::create([
            'tanggal' => today()->addDay()->toDateString(),
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:00',
            'kapasitas' => 3,
            'terisi' => 1,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->pesanan = Pesanan::create([
            'kode_pesanan' => 'PMM-20260924-001',
            'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'id_slot' => $slot->id_slot,
            'keluhan' => 'Mesin bergetar saat idling.',
            'status' => Pesanan::STATUS_DITERIMA,
            'total_biaya' => 270000,
            'waktu_pesan' => now()->subHour(),
        ]);

        // Dua layanan: 45 + 60 menit → saran target 105 menit.
        foreach ([['Ganti Oli Mesin', 45], ['Servis Rem', 60]] as [$nama, $estimasi]) {
            $layanan = JenisLayanan::create([
                'nama_layanan' => $nama,
                'harga_jasa' => 150000,
                'estimasi_menit' => $estimasi,
            ]);

            DetailLayanan::create([
                'id_pesanan' => $this->pesanan->id_pesanan,
                'id_layanan' => $layanan->id_layanan,
                'jumlah' => 1,
                'harga_jasa' => 150000,
                'subtotal' => 150000,
            ]);
        }

        $this->tokenAdmin = $this->admin->createToken('test')->plainTextToken;
        $this->tokenPemilik = $this->pemilik->createToken('test')->plainTextToken;
        $this->tokenPelanggan = $this->pelangganUser->createToken('test')->plainTextToken;
    }

    /**
     * Header Authorization untuk role tertentu.
     *
     * @return array<string, string>
     */
    /**
     * Token bearer untuk role tertentu.
     *
     * Di produksi AuthManager dibuat ulang tiap request, tetapi di dalam satu
     * test instance aplikasi dipakai ulang. Sanctum memakai `RequestGuard` yang
     * menyimpan `user` hasil resolusi pertama, dan `setRequest()` tidak
     * mengosongkannya — sehingga tanpa reset, user dari request sebelumnya
     * bocor ke request berikutnya. Akibatnya skenario berganti role dalam satu
     * test (mis. admin reschedule, lalu pelanggan membaca timeline) diotorisasi
     * memakai role yang salah.
     *
     * Reset dilakukan di sini, bukan di `call()`, agar test yang memakai
     * `actingAs()` (guard sesi) tidak kehilangan user-nya.
     *
     * @return array<string, string>
     */
    protected function sebagai(string $role): array
    {
        $this->app['auth']->forgetGuards();

        $token = match ($role) {
            'admin' => $this->tokenAdmin,
            'pemilik' => $this->tokenPemilik,
            'pelanggan' => $this->tokenPelanggan,
        };

        return ['Authorization' => 'Bearer '.$token];
    }

    /**
     * Tandai mekanik sudah mulai bekerja, sehingga state countdown bukan `pending`.
     */
    protected function mulaiPengerjaan(?\DateTimeInterface $waktu = null): void
    {
        Pengerjaan::create([
            'id_pesanan' => $this->pesanan->id_pesanan,
            'id_mekanik' => Mekanik::create([
                'nama' => 'Andi Wijaya',
                'spesialis' => 'mesin',
                'aktif' => true,
            ])->id_mekanik,
            'dicatat_oleh' => $this->admin->id_user,
            'waktu_mulai' => $waktu ?? now(),
        ]);
    }

    /**
     * Tetapkan deadline langsung lewat service, melewati HTTP.
     */
    protected function beriDeadline(int $menitDariSekarang, int $threshold = 30): JadwalPesanan
    {
        return app(DeadlineService::class)->setDeadline(
            $this->pesanan,
            now()->addMinutes($menitDariSekarang),
            $threshold,
            $this->admin->id_user,
        );
    }

    /**
     * Target selesai dalam format `<input type="datetime-local">`.
     *
     * Rute RESCHEDULE memakai format ini (bukan ISO-8601), karena nilainya
     * datang dari datetime-local yang tidak menyertakan offset. Pengirimannya
     * harus konsisten dengan form asli, kalau tidak validasinya menolak.
     * Aksi TERIMA tidak lagi memakainya — di sana yang dikirim durasi menit.
     *
     * @param  int  $jamDariSekarang  boleh negatif untuk waktu lampau
     */
    protected function targetWeb(int $jamDariSekarang): string
    {
        return WaktuBisnis::sekarang()
            ->addHours($jamDariSekarang)
            ->format('Y-m-d\TH:i');
    }

    /**
     * Saran perkiraan selesai dari total estimasi layanan fixture.
     *
     * Dua layanan 45 + 60 menit → 105 menit.
     */
    protected function saranMenit(): int
    {
        return $this->pesanan->totalEstimasiMenit();
    }
}
