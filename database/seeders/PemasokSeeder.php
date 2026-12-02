<?php

namespace Database\Seeders;

use App\Models\Pemasok;
use Illuminate\Database\Seeder;

/**
 * Contoh pemasok untuk demo dan pengujian formulir pembelian.
 */
class PemasokSeeder extends Seeder
{
    public function run(): void
    {
        $daftar = [
            ['Toko Oli Jaya', '081311002211', 'Jl. Raya Bekasi No. 45, Bekasi'],
            ['Bengkel Mitra Sejati', '081298334455', 'Jl. Ahmad Yani No. 12, Bandung'],
            ['Distributor Aki Nusantara', '081377889900', 'Jl. Industri Raya No. 8, Jakarta Timur'],
        ];

        foreach ($daftar as [$nama, $noHp, $alamat]) {
            Pemasok::create([
                'nama' => $nama,
                'no_hp' => $noHp,
                'alamat' => $alamat,
                'aktif' => true,
            ]);
        }
    }
}
