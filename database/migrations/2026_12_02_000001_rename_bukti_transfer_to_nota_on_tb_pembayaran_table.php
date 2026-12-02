<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ganti nama kolom bukti_transfer menjadi nota agar sesuai istilah nota bengkel.
 * Migration lama tidak diubah supaya database yang sudah jalan ikut berganti.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('tb_pembayaran', 'bukti_transfer')
            && ! Schema::hasColumn('tb_pembayaran', 'nota')) {
            Schema::table('tb_pembayaran', function (Blueprint $table) {
                $table->renameColumn('bukti_transfer', 'nota');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tb_pembayaran', 'nota')
            && ! Schema::hasColumn('tb_pembayaran', 'bukti_transfer')) {
            Schema::table('tb_pembayaran', function (Blueprint $table) {
                $table->renameColumn('nota', 'bukti_transfer');
            });
        }
    }
};
