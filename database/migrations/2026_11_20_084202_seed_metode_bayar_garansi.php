<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('tb_metode_bayar')->where('nama_metode', 'Garansi')->exists()) {
            return;
        }

        DB::table('tb_metode_bayar')->insert([
            'nama_metode' => 'Garansi',
            'jenis' => 'garansi',
            'no_rekening' => null,
            'atas_nama' => null,
            'aktif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('tb_metode_bayar')->where('nama_metode', 'Garansi')->delete();
    }
};
