<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table) {
            $table->boolean('selesai_dengan_catatan')->default(false);
            $table->string('catatan_selesai', 255)->nullable();
            $table->index(['status', 'selesai_dengan_catatan']);
        });
    }

    public function down(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table) {
            $table->dropIndex(['status', 'selesai_dengan_catatan']);
            $table->dropColumn(['selesai_dengan_catatan', 'catatan_selesai']);
        });
    }
};
