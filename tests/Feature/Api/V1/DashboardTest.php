<?php

namespace Tests\Feature\Api\V1;

use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\User;
use Database\Seeders\MobilSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_returns_latest_customer_orders_from_seeded_data(): void
    {
        $this->seed([UserSeeder::class, MobilSeeder::class]);

        $customer = User::where('email', UserSeeder::EMAIL_BUDI)->firstOrFail();
        $otherCustomer = User::where('email', UserSeeder::EMAIL_SITI)->firstOrFail();
        $vehicles = $customer->pelanggan->mobil()->orderBy('id_mobil')->get();
        $otherVehicle = $otherCustomer->pelanggan->mobil()->firstOrFail();

        $this->buatPesanan(
            $customer,
            $vehicles[0],
            'PMM-20260920-001',
            Pesanan::STATUS_MENUNGGU,
            '2026-09-20 09:00:00',
        );
        $latestActive = $this->buatPesanan(
            $customer,
            $vehicles[1],
            'PMM-20260921-001',
            Pesanan::STATUS_DIKERJAKAN,
            '2026-09-21 10:00:00',
        );
        $latestActive->riwayatStatus()->createMany([
            [
                'status' => Pesanan::STATUS_MENUNGGU,
                'keterangan' => 'Pesanan diajukan.',
                'waktu' => '2026-09-21 09:00:00',
            ],
            [
                'status' => Pesanan::STATUS_DIKERJAKAN,
                'keterangan' => 'Servis dimulai.',
                'waktu' => '2026-09-21 10:00:00',
            ],
        ]);

        $this->buatPesanan(
            $customer,
            $vehicles[0],
            'PMM-20260910-001',
            Pesanan::STATUS_SELESAI,
            '2026-09-10 10:00:00',
            100000,
        );
        $this->buatPesanan(
            $customer,
            $vehicles[0],
            'PMM-20260911-001',
            Pesanan::STATUS_SELESAI,
            '2026-09-11 10:00:00',
            110000,
        );
        $this->buatPesanan(
            $customer,
            $vehicles[0],
            'PMM-20260912-001',
            Pesanan::STATUS_SELESAI,
            '2026-09-12 10:00:00',
            120000,
        );
        $newestCompleted = $this->buatPesanan(
            $customer,
            $vehicles[0],
            'PMM-20260913-001',
            Pesanan::STATUS_SELESAI,
            '2026-09-13 10:00:00',
            130000,
        );
        $otherOrder = $this->buatPesanan(
            $otherCustomer,
            $otherVehicle,
            'PMM-20260930-001',
            Pesanan::STATUS_DIKERJAKAN,
            '2026-09-30 10:00:00',
        );

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Beranda berhasil dimuat')
            ->assertJsonStructure([
                'data' => [
                    'nama',
                    'jumlah_mobil',
                    'timezone',
                    'servis_aktif' => [
                        'id_pesanan',
                        'kode_pesanan',
                        'status',
                        'mobil' => ['merk', 'tipe', 'plat_nomor'],
                        'riwayat_status' => [['status', 'judul', 'keterangan', 'waktu']],
                    ],
                    'riwayat' => [[
                        'id_pesanan',
                        'kode_pesanan',
                        'status',
                        'mobil' => ['merk', 'tipe', 'plat_nomor'],
                        'total_biaya',
                        'waktu_pesan',
                    ]],
                ],
            ])
            ->assertJsonPath('data.nama', 'Budi Santoso')
            ->assertJsonPath('data.jumlah_mobil', 2)
            ->assertJsonPath('data.servis_aktif.id_pesanan', $latestActive->id_pesanan)
            ->assertJsonPath('data.servis_aktif.status', Pesanan::STATUS_DIKERJAKAN)
            ->assertJsonPath('data.servis_aktif.mobil.merk', 'Honda')
            ->assertJsonPath('data.servis_aktif.riwayat_status.0.status', Pesanan::STATUS_MENUNGGU)
            ->assertJsonPath('data.servis_aktif.riwayat_status.1.status', Pesanan::STATUS_DIKERJAKAN)
            ->assertJsonPath('data.servis_aktif.riwayat_status.1.judul', 'Dikerjakan')
            ->assertJsonPath('data.timezone', 'Asia/Jakarta')
            ->assertJsonPath('data.servis_aktif.riwayat_status.0.waktu', '2026-09-21T09:00:00Z')
            ->assertJsonPath('data.servis_aktif.riwayat_status.1.waktu', '2026-09-21T10:00:00Z')
            ->assertJsonPath('data.riwayat.0.waktu_pesan', '2026-09-13T10:00:00Z')
            ->assertJsonCount(3, 'data.riwayat')
            ->assertJsonPath('data.riwayat.0.id_pesanan', $newestCompleted->id_pesanan)
            ->assertJsonPath('data.riwayat.0.total_biaya', 130000)
            ->assertJsonPath('data.riwayat.2.kode_pesanan', 'PMM-20260911-001')
            ->assertJsonMissing(['kode_pesanan' => 'PMM-20260910-001'])
            ->assertJsonMissing(['kode_pesanan' => $otherOrder->kode_pesanan]);

    }

    public function test_dashboard_returns_empty_order_sections_when_customer_has_no_orders(): void
    {
        $this->seed([UserSeeder::class, MobilSeeder::class]);
        $customer = User::where('email', UserSeeder::EMAIL_BUDI)->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.servis_aktif', null)
            ->assertJsonPath('data.riwayat', []);
    }

    public function test_dashboard_requires_customer_role_and_profile(): void
    {
        $this->seed(UserSeeder::class);

        $admin = User::where('email', UserSeeder::EMAIL_ADMIN)->firstOrFail();
        $admin->pelanggan()->create([
            'nama' => 'Admin Bukan Pelanggan',
            'no_hp' => $admin->no_hp,
            'alamat' => null,
        ]);
        $owner = User::where('email', UserSeeder::EMAIL_PEMILIK)->firstOrFail();
        $profilelessCustomer = User::factory()->create(['role' => User::ROLE_PELANGGAN]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/dashboard')
            ->assertForbidden()
            ->assertJsonPath('data.kode', 'FORBIDDEN');

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/dashboard')
            ->assertForbidden()
            ->assertJsonPath('data.kode', 'FORBIDDEN');

        $this->actingAs($profilelessCustomer, 'sanctum')
            ->getJson('/api/v1/dashboard')
            ->assertNotFound()
            ->assertJsonPath('data.kode', 'NOT_FOUND');
    }

    public function test_dashboard_requires_authentication(): void
    {
        $this->getJson('/api/v1/dashboard')
            ->assertUnauthorized()
            ->assertJsonPath('data.kode', 'UNAUTHENTICATED');
    }

    private function buatPesanan(
        User $user,
        Mobil $mobil,
        string $kode,
        string $status,
        string $waktuPesan,
        float $totalBiaya = 0,
    ): Pesanan {
        return Pesanan::create([
            'kode_pesanan' => $kode,
            'id_pelanggan' => $user->pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'keluhan' => 'Servis rutin.',
            'status' => $status,
            'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => $totalBiaya,
            'waktu_pesan' => $waktuPesan,
        ]);
    }
}
