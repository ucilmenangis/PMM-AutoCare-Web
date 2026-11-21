<?php

namespace Database\Seeders;

use App\Models\MetodeBayar;
use Illuminate\Database\Seeder;

class MetodeBayarSeeder extends Seeder
{
    /**
     * Metode pembayaran manual dan metode khusus sistem untuk garansi Rp 0.
     */
    public function run(): void
    {
        MetodeBayar::updateOrCreate(['nama_metode' => 'Transfer Bank BRI'], [
            'jenis' => 'transfer',
            'no_rekening' => '1234-01-567890-53-1',
            'atas_nama' => 'Bengkel PMM Auto Care',
            'aktif' => true,
        ]);

        MetodeBayar::updateOrCreate(['nama_metode' => 'Tunai di Bengkel'], [
            'jenis' => 'tunai',
            'aktif' => true,
        ]);

        MetodeBayar::updateOrCreate(['nama_metode' => 'Garansi'], [
            'jenis' => 'garansi',
            'aktif' => true,
        ]);
    }
}
