<?php

namespace Database\Seeders;

use App\Models\Mekanik;
use Illuminate\Database\Seeder;

class MekanikSeeder extends Seeder
{
    /**
     * Keahlian disimpan di tabel pivot; satu mekanik boleh punya beberapa.
     * Idempoten per nama supaya seeder aman dijalankan ulang.
     */
    public function run(): void
    {
        $mekanik = [
            ['Andi Wijaya', ['mesin'], '081255500011'],
            ['Joko Susilo', ['kelistrikan', 'mesin'], '081255500022'],
            ['Hendra Gunawan', ['kaki-kaki'], '081255500033'],
            ['Bayu Setiawan', ['body & cat'], '081255500044'],
            ['Rudi Hartono', ['mesin'], '081255500055'],
            ['Fajar Nugroho', ['kaki-kaki', 'kelistrikan'], '081255500066'],
            ['Doni Saputra', ['body & cat', 'mesin'], '081255500077'],
        ];

        foreach ($mekanik as [$nama, $keahlian, $noHp]) {
            $data = Mekanik::updateOrCreate(
                ['nama' => $nama],
                [
                    'no_hp' => $noHp,
                    'aktif' => true,
                ],
            );

            $data->keahlian()->delete();
            $data->keahlian()->createMany(
                collect($keahlian)->map(fn (string $nilai): array => ['keahlian' => $nilai])->all()
            );
        }
    }
}
