<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fitur pindah pemilik dihapus 4 November 2026; tabel jejaknya ikut dihapus
     * dari database yang sudah sempat menjalankan migration pembuatnya.
     */
    public function up(): void
    {
        Schema::dropIfExists('tb_pemindahan_mobil');
    }

    public function down(): void
    {
        // Tidak dibuat ulang: fiturnya sudah tidak ada.
    }
};
