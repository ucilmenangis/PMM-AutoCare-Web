<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Persetujuan sparepart punya batas waktu: pengingat dikirim sekali, lalu
     * otomatis ditolak sistem bila pelanggan tidak menjawab.
     */
    public function up(): void
    {
        Schema::table('tb_detail_sparepart', function (Blueprint $table) {
            $table->dateTime('batas_jawab_at')->nullable()->after('status_persetujuan');
            $table->dateTime('diingatkan_at')->nullable()->after('batas_jawab_at');
            $table->boolean('ditolak_otomatis')->default(false)->after('diputuskan_at');
        });
    }

    public function down(): void
    {
        Schema::table('tb_detail_sparepart', function (Blueprint $table) {
            $table->dropColumn(['batas_jawab_at', 'diingatkan_at', 'ditolak_otomatis']);
        });
    }
};
