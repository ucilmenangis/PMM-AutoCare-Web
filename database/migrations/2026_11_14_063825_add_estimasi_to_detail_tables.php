<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penanda jenis batas persetujuan dan alasan penolakan dari pelanggan.
     */
    public function up(): void
    {
        foreach (['tb_detail_layanan', 'tb_detail_sparepart'] as $tabel) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->enum('jenis_persetujuan', ['estimasi_awal', 'tambahan'])
                    ->nullable()
                    ->after('status_persetujuan');
                $table->string('alasan_pelanggan', 255)
                    ->nullable()
                    ->after('ditolak_otomatis');
            });

            // Baris lama yang masih menunggu pasti tambahan saat dikerjakan.
            DB::table($tabel)->where('status_persetujuan', 'menunggu')->update([
                'jenis_persetujuan' => 'tambahan',
            ]);
        }
    }

    public function down(): void
    {
        foreach (['tb_detail_layanan', 'tb_detail_sparepart'] as $tabel) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->dropColumn(['jenis_persetujuan', 'alasan_pelanggan']);
            });
        }
    }
};
