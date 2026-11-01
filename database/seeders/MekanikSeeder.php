<?php

namespace Database\Seeders;

use App\Models\Mekanik;
use Illuminate\Database\Seeder;

class MekanikSeeder extends Seeder
{
    public function run(): void
    {
        // Keahlian disimpan di tabel pivot; satu mekanik boleh punya beberapa.
        $mekanik = [
            ['Andi Wijaya', ['mesin'], '081255500011'],
            ['Joko Susilo', ['kelistrikan', 'mesin'], '081255500022'],
            ['Hendra Gunawan', ['kaki-kaki'], '081255500033'],
            ['Bayu Setiawan', ['body & cat'], '081255500044'],
        ];

        foreach ($mekanik as [$nama, $keahlian, $noHp]) {
            $data = Mekanik::create([
                'nama' => $nama,
                'no_hp' => $noHp,
                'aktif' => true,
            ]);

            $data->keahlian()->createMany(
                collect($keahlian)->map(fn (string $nilai): array => ['keahlian' => $nilai])->all()
            );
        }
    }
}
