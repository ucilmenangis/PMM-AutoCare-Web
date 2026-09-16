<?php

namespace Database\Seeders;

use App\Models\Sparepart;
use Illuminate\Database\Seeder;

class SparepartSeeder extends Seeder
{
    public function run(): void
    {
        $sparepart = [
            ['Oli Mesin 5W-30', 'liter', 85000, 40, 10],
            ['Filter Oli', 'pcs', 45000, 25, 5],
            ['Filter Udara', 'pcs', 95000, 18, 5],
            ['Kampas Rem Depan', 'set', 275000, 12, 4],
            ['Busi Iridium', 'pcs', 75000, 30, 8],
            ['Aki 12V 45Ah', 'unit', 850000, 6, 2],
        ];

        foreach ($sparepart as [$nama, $satuan, $harga, $stok, $minimal]) {
            Sparepart::create([
                'nama' => $nama,
                'satuan' => $satuan,
                'harga' => $harga,
                'stok' => $stok,
                'stok_minimal' => $minimal,
            ]);
        }
    }
}
