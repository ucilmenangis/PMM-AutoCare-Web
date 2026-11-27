<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda jawaban persetujuan yang dicatat admin dari telepon pelanggan,
 * bukan ditekan pelanggan sendiri di aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['tb_detail_layanan', 'tb_detail_sparepart'] as $tabel) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->boolean('dicatat_admin')->default(false)->after('ditolak_otomatis');
            });
        }
    }

    public function down(): void
    {
        foreach (['tb_detail_layanan', 'tb_detail_sparepart'] as $tabel) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->dropColumn('dicatat_admin');
            });
        }
    }
};
