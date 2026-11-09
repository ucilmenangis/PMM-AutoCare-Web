<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Alasan bengkel menambah sparepart saat dikerjakan, dibaca pelanggan sebelum
     * menyetujui. Baris lama tidak punya alasan, jadi kolomnya nullable.
     */
    public function up(): void
    {
        Schema::table('tb_detail_sparepart', function (Blueprint $table) {
            $table->string('alasan', 255)->nullable()->after('subtotal');
        });
    }

    public function down(): void
    {
        Schema::table('tb_detail_sparepart', function (Blueprint $table) {
            $table->dropColumn('alasan');
        });
    }
};
