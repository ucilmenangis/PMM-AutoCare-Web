<?php

namespace Database\Seeders;

use App\Models\SlotJadwal;
use App\Support\WaktuBisnis;
use Illuminate\Database\Seeder;

/**
 * Jadwal booking demo disiapkan untuk hari seed dan besok, sama seperti
 * `slot:buat-otomatis --hari=2`, supaya pesanan contoh berelasi dengan slot.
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

        foreach (range(0, 1) as $offset) {
            $tanggal = WaktuBisnis::hariIni()->addDays($offset)->toDateString();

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
}
