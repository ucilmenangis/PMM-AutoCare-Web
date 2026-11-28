<?php

namespace Tests;

use App\Models\Mekanik;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Isi form tes mekanik yang wajib dikirim saat admin menekan Siap Dicek.
     *
     * @return array{id_mekanik: int, keluhan_teratasi: bool, uji_jalan: bool, cek_keselamatan: bool, catatan: string}
     */
    protected function tesAkhir(): array
    {
        $mekanik = Mekanik::firstOrCreate(['nama' => 'Penguji Tes'], ['aktif' => true]);

        return [
            'id_mekanik' => $mekanik->id_mekanik,
            'keluhan_teratasi' => true,
            'uji_jalan' => true,
            'cek_keselamatan' => true,
            'catatan' => 'Keluhan tidak muncul setelah uji jalan.',
        ];
    }
}
