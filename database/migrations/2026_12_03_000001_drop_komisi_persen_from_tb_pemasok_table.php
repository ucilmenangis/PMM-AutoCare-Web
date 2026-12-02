<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Komisi dihitung otomatis dari selisih harga jual dan harga beli sparepart,
 * jadi persen manual di pemasok tidak dipakai lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_pemasok', function (Blueprint $table) {
            $table->dropColumn('komisi_persen');
        });
    }

    public function down(): void
    {
        Schema::table('tb_pemasok', function (Blueprint $table) {
            $table->decimal('komisi_persen', 5, 2)->default(0)->after('nama');
        });
    }
};
