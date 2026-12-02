<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Satu sparepart hanya boleh muncul sekali per nota pembelian. Sebelumnya
 * aturan ini hanya dijaga validasi aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_pembelian_detail', function (Blueprint $table) {
            $table->unique(['id_pembelian', 'id_sparepart'], 'pembelian_detail_sparepart_unik');
        });
    }

    public function down(): void
    {
        Schema::table('tb_pembelian_detail', function (Blueprint $table) {
            $table->dropUnique('pembelian_detail_sparepart_unik');
        });
    }
};
