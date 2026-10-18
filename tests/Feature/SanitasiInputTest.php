<?php

namespace Tests\Feature;

use App\Models\JenisLayanan;
use App\Models\Mobil;
use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SanitasiInputTest extends TestCase
{
    use RefreshDatabase;

    private ?SlotJadwal $slot = null;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-09-30 03:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_profil_admin_menolak_no_hp_berisi_huruf(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Alif Admin']);

        $this->actingAs($admin)
            ->put(route('admin.profil.update'), [
                'name' => 'Alif Admin',
                'email' => $admin->email,
                'no_hp' => '08abc123456',
            ])
            ->assertSessionHasErrors('no_hp');

        $this->actingAs($admin)
            ->put(route('admin.profil.update'), [
                'name' => 'Alif Admin',
                'email' => $admin->email,
                'no_hp' => '0812 3456 7890',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('081234567890', $admin->fresh()->no_hp);
    }

    public function test_registrasi_menolak_no_hp_dan_nama_tidak_wajar(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'nama' => 'Budi <script>',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'no_hp' => 'nomor saya',
        ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['errors' => ['nama', 'no_hp']]]);
    }

    public function test_plat_diseragamkan_dan_format_salah_ditolak(): void
    {
        $user = User::factory()->pelanggan()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/mobil', ['plat_nomor' => 'n1234ab', 'merk' => 'Toyota', 'tipe' => 'Avanza', 'tahun' => 2018])
            ->assertCreated();

        $this->assertSame('N 1234 AB', Mobil::sole()->plat_nomor);

        // Plat yang sama dengan penulisan berbeda tetap dianggap duplikat.
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/mobil', ['plat_nomor' => 'N  1234 ab', 'merk' => 'Honda', 'tipe' => 'Jazz', 'tahun' => 2019])
            ->assertStatus(422);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/mobil', ['plat_nomor' => 'PLAT ASAL', 'merk' => 'Honda', 'tipe' => 'Jazz', 'tahun' => 2019])
            ->assertStatus(422);

        $this->assertSame(1, Mobil::count());
    }

    /** Keluhan berisi simbol ditolak dengan error, bukan dibersihkan diam-diam. */
    public function test_keluhan_menolak_simbol_tapi_menerima_tanda_baca_wajar(): void
    {
        $admin = User::factory()->admin()->create();
        [$pelanggan, $mobil] = $this->pelangganDenganMobil('N 1111 AA');

        foreach (['ganti oli <script>', 'oli #$%@ bocor'] as $simbol) {
            $this->actingAs($admin)
                ->post(route('admin.pesanan.store'), $this->payloadPesanan($pelanggan, $mobil, $simbol))
                ->assertSessionHasErrors('keluhan');
        }

        $this->assertSame(0, Pesanan::count());

        $this->actingAs($admin)
            ->post(route('admin.pesanan.store'), $this->payloadPesanan(
                $pelanggan, $mobil, 'Ganti oli & tune-up (servis berkala), cek rem.'
            ))
            ->assertSessionHasNoErrors();

        $this->assertSame('Ganti oli & tune-up (servis berkala), cek rem.', Pesanan::sole()->keluhan);
    }

    /** Detail layanan 21 baris ditolak (plafon 20). */
    public function test_detail_layanan_melebihi_plafon_ditolak(): void
    {
        $user = User::factory()->pelanggan()->create();
        $mobil = $user->pelanggan->mobil()->create([
            'plat_nomor' => 'N 2222 BB', 'merk' => 'Toyota', 'tipe' => 'Avanza', 'tahun' => 2018,
        ]);

        $detail = [];
        for ($i = 1; $i <= 21; $i++) {
            $layanan = JenisLayanan::create([
                'nama_layanan' => 'Layanan '.$i, 'kategori' => 'Perawatan',
                'harga_jasa' => 50000, 'estimasi_menit' => 30, 'aktif' => true,
            ]);
            $detail[] = ['id_layanan' => $layanan->id_layanan, 'jumlah' => 1];
        }

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/pesanan', [
                'id_mobil' => $mobil->id_mobil,
                'id_slot' => $this->slot()->id_slot,
                'keluhan' => 'Servis berkala dan ganti semua cairan.',
                'detail_layanan' => $detail,
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['errors' => ['detail_layanan']]]);
    }

    /** Password login raksasa ditolak sebelum kredensial dicek. */
    public function test_login_menolak_password_raksasa(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'ada@example.com',
            'password' => str_repeat('a', 300),
        ])->assertStatus(422);
    }

    /** Filter slot dengan tanggal sampah tidak crash 500. */
    public function test_filter_slot_tanggal_sampah_kembali_ke_default(): void
    {
        $admin = User::factory()->admin()->create();
        $this->slot();

        $this->actingAs($admin)
            ->get(route('admin.slot.index', ['dari' => 'bukan-tanggal', 'sampai' => '2026-13-99']))
            ->assertOk();
    }

    /** Alamat berisi simbol ditolak saat registrasi. */
    public function test_registrasi_menolak_alamat_bersimbol(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'nama' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'no_hp' => '081234567890',
            'alamat' => 'Jl. Merdeka No.1</b>',
        ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['errors' => ['alamat']]]);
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

    private function slot(): SlotJadwal
    {
        // Slot dibuat sekali per test agar unik (tanggal+jam harus unik di DB).
        return $this->slot ??= SlotJadwal::create([
            'tanggal' => '2026-10-01', 'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
            'kapasitas' => 2, 'terisi' => 0, 'status' => SlotJadwal::STATUS_DIBUKA,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadPesanan($pelanggan, Mobil $mobil, string $keluhan): array
    {
        $layanan = JenisLayanan::first() ?? JenisLayanan::create([
            'nama_layanan' => 'Servis Berkala', 'kategori' => 'Perawatan',
            'harga_jasa' => 250000, 'estimasi_menit' => 60, 'aktif' => true,
        ]);

        return [
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'id_slot' => $this->slot()->id_slot,
            'keluhan' => $keluhan,
            'detail_layanan' => [['id_layanan' => $layanan->id_layanan, 'jumlah' => 1]],
        ];
    }
}
