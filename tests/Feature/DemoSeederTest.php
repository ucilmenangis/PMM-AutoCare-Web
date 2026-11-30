<?php

namespace Tests\Feature;

use App\Models\Pelanggan;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_data_demo_tidak_memiliki_pesanan_aktif_ganda(): void
    {
        $this->seed();

        $this->assertFalse(Pesanan::whereIn('status', Pesanan::STATUS_AKTIF)
            ->selectRaw('id_mobil, count(*) as jumlah')
            ->groupBy('id_mobil')->havingRaw('count(*) > 1')->exists());

        $budi = Pelanggan::whereHas('user', fn ($query) => $query->where('email', UserSeeder::EMAIL_BUDI))->firstOrFail();
        $this->assertSame(2, Pesanan::where('id_pelanggan', $budi->id_pelanggan)->whereNotNull('tidak_datang_at')->where('tidak_datang_at', '>=', now()->subDays(30))->count());

        $agus = Pelanggan::whereHas('user', fn ($query) => $query->where('email', UserSeeder::EMAIL_AGUS))->firstOrFail();
        $siap = Pesanan::where('id_pelanggan', $agus->id_pelanggan)->where('status', Pesanan::STATUS_SIAP_DICEK)->firstOrFail();
        $this->assertSame(2, $siap->hari_inap);
    }

    public function test_mekanik_tidak_mengerjakan_lebih_dari_satu_mobil(): void
    {
        $this->seed();

        $this->assertFalse(Pengerjaan::whereNotNull('waktu_mulai')
            ->whereNull('dilepas_at')
            ->whereHas('pesanan', fn ($query) => $query->where('status', Pesanan::STATUS_DIKERJAKAN))
            ->selectRaw('id_mekanik, count(*) as jumlah')
            ->groupBy('id_mekanik')->havingRaw('count(*) > 1')->exists());
    }
}
