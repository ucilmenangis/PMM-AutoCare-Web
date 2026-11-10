<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jasa yang ditambah saat pesanan dikerjakan menunggu persetujuan pelanggan,
     * sama seperti sparepart tambahan. Baris lama otomatis `disetujui`.
     */
    public function up(): void
    {
        Schema::table('tb_detail_layanan', function (Blueprint $table) {
            $table->string('alasan', 255)->nullable()->after('subtotal');
            $table->enum('status_persetujuan', ['disetujui', 'menunggu', 'ditolak'])
                ->default('disetujui')
                ->after('alasan');
            $table->dateTime('batas_jawab_at')->nullable()->after('status_persetujuan');
            $table->dateTime('diingatkan_at')->nullable()->after('batas_jawab_at');
            $table->dateTime('diputuskan_at')->nullable()->after('diingatkan_at');
            $table->boolean('ditolak_otomatis')->default(false)->after('diputuskan_at');
        });
    }

    public function down(): void
    {
        Schema::table('tb_detail_layanan', function (Blueprint $table) {
            $table->dropColumn(['alasan', 'status_persetujuan', 'batas_jawab_at', 'diingatkan_at', 'diputuskan_at', 'ditolak_otomatis']);
        });
    }
};
