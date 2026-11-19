<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_detail_layanan', function (Blueprint $table) {
            $table->boolean('ditanggung_bengkel')->default(false);
            $table->string('alasan_ditanggung', 255)->nullable();
            $table->boolean('kerusakan_lain')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('tb_detail_layanan', function (Blueprint $table) {
            $table->dropColumn(['ditanggung_bengkel', 'alasan_ditanggung', 'kerusakan_lain']);
        });
    }
};
