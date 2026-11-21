<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table) {
            $table->boolean('bukan_garansi')->default(false)->after('id_pesanan_asal');
            $table->string('alasan_bukan_garansi', 255)->nullable()->after('bukan_garansi');
            $table->index(['id_pesanan_asal', 'bukan_garansi'], 'tb_pesanan_garansi_index');
        });
    }

    public function down(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table) {
            $table->dropIndex('tb_pesanan_garansi_index');
            $table->dropColumn(['bukan_garansi', 'alasan_bukan_garansi']);
        });
    }
};
