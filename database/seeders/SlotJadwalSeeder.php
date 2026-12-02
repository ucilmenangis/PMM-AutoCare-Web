<?php

namespace Database\Seeders;

use App\Models\SlotJadwal;
use App\Support\WaktuBisnis;
use Illuminate\Database\Seeder;

/**
 * Jadwal booking demo disiapkan untuk hari seed berjalan, supaya pesanan
 * contoh langsung berelasi dengan slot pada tanggal yang sama.
 */
class SlotJadwalSeeder extends Seeder
{
    public function run(): void
    {
        $jamKerja = [
            ['08:30', '10:30'],
            ['10:30', '12:30'],
            ['13:30', '15:30'],
            ['15:30', '17:30'],
        ];

        $tanggal = WaktuBisnis::hariIni()->toDateString();

        foreach ($jamKerja as [$mulai, $selesai]) {
            SlotJadwal::create([
                'tanggal' => $tanggal,
                'jam_mulai' => $mulai,
                'jam_selesai' => $selesai,
                'kapasitas' => 3,
                'terisi' => 0,
                'status' => SlotJadwal::STATUS_DIBUKA,
            ]);
        }
    }
}
