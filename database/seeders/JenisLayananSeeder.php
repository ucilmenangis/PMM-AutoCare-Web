<?php

namespace Database\Seeders;

use App\Models\JenisLayanan;
use Illuminate\Database\Seeder;

class JenisLayananSeeder extends Seeder
{
    public function run(): void
    {
        $layanan = [
            ['Ganti Oli Mesin', 'perawatan rutin', 150000, 45, true],
            ['Servis Rem', 'kaki-kaki', 120000, 60, true],
            ['Tune Up Mesin', 'mesin', 350000, 120, true],
            ['Ganti Filter Udara', 'perawatan rutin', 75000, 30, true],
            ['Servis Kelistrikan', 'kelistrikan', 200000, 90, true],
            ['Balancing & Spooring', 'kaki-kaki', 250000, 75, true],
            ['Cuci Mobil & Salon', 'perawatan rutin', 90000, 60, true],
            ['Ganti Kampas Kopling', 'mesin', 450000, 180, true],
            // Contoh layanan nonaktif: tidak ditawarkan ke pelanggan, tetap tampil di menu Layanan.
            ['Pasang Kaca Film', 'body & cat', 300000, 120, false],
        ];

        foreach ($layanan as [$nama, $kategori, $harga, $estimasi, $aktif]) {
            JenisLayanan::create([
                'nama_layanan' => $nama,
                'kategori' => $kategori,
                'harga_jasa' => $harga,
                'estimasi_menit' => $estimasi,
                'aktif' => $aktif,
            ]);
        }
    }
}
