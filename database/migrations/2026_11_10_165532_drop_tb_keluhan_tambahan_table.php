<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel dari rancangan awal yang tidak pernah diisi. Temuan saat pengerjaan
     * sekarang dicatat sebagai jasa atau sparepart tambahan yang disetujui pelanggan.
     */
    public function up(): void
    {
        Schema::dropIfExists('tb_keluhan_tambahan');
    }

    public function down(): void
    {
        // Tidak dibuat ulang: fiturnya digantikan persetujuan jasa dan sparepart tambahan.
    }
};
