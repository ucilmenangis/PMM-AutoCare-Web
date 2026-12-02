<?php

namespace Database\Seeders;

use App\Models\Pemasok;
use Illuminate\Database\Seeder;

/**
 * Contoh pemasok untuk demo dan pengujian formulir pembelian.
 * Idempoten per nama: aman dijalankan ulang untuk memperbarui komisi.
 */
class PemasokSeeder extends Seeder
{
    public function run(): void
    {
        $daftar = [
            ['Toko Oli Jaya', 5, '081311002211', 'Jl. Raya Bekasi No. 45, Bekasi', 'Langganan oli bulanan'],
            ['Bengkel Mitra Sejati', 3, '081298334455', 'Jl. Ahmad Yani No. 12, Bandung', 'Tukar sparepart antar bengkel'],
            ['Distributor Aki Nusantara', 7, '081377889900', 'Jl. Industri Raya No. 8, Jakarta Timur', 'Aki dan kelistrikan'],
            ['Toko Sparepart Sinar Jaya', 4, '081355667788', 'Jl. Diponegoro No. 21, Surabaya', 'Kampas, filter, busi'],
            ['CV Ban Nusantara', 6, '081344556677', 'Jl. Magelang Km. 7, Yogyakarta', 'Ban dan balancing'],
        ];

        foreach ($daftar as [$nama, $komisi, $noHp, $alamat, $catatan]) {
            Pemasok::updateOrCreate(
                ['nama' => $nama],
                [
                    'komisi_persen' => $komisi,
                    'no_hp' => $noHp,
                    'alamat' => $alamat,
                    'catatan' => $catatan,
                    'aktif' => true,
                ],
            );
        }
    }
}
