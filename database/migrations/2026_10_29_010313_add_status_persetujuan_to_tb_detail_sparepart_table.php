<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sparepart tambahan saat pesanan dikerjakan menunggu persetujuan pelanggan.
     * Baris lama otomatis `disetujui`, jadi total dan stok lama tidak berubah.
     */
    public function up(): void
    {
        Schema::table('tb_detail_sparepart', function (Blueprint $table) {
            $table->enum('status_persetujuan', ['disetujui', 'menunggu', 'ditolak'])
                ->default('disetujui')
                ->after('subtotal');
            $table->dateTime('diputuskan_at')->nullable()->after('status_persetujuan');
        });
    }

    public function down(): void
    {
        Schema::table('tb_detail_sparepart', function (Blueprint $table) {
            $table->dropColumn(['status_persetujuan', 'diputuskan_at']);
        });
    }
};
