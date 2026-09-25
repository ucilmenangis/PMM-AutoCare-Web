<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Perluasan riwayat status untuk mencatat peristiwa domain deadline
     * (PRD fitur deadline § 7.2).
     *
     * Kolom `status` yang lama tetap dipakai sebagai baseline history pesanan.
     * `jenis_peristiwa` membedakan perubahan status biasa dari peristiwa
     * deadline, sehingga satu timeline tetap bisa memuat keduanya.
     */
    public function up(): void
    {
        Schema::table('tb_riwayat_status', function (Blueprint $table) {
            // status_changed | deadline_set | deadline_rescheduled |
            // deadline_warning | deadline_overdue
            $table->string('jenis_peristiwa', 30)->default('status_changed')->after('status');
            // Detail tambahan (mis. versi, target lama/baru) tanpa menambah kolom.
            $table->json('metadata')->nullable()->after('keterangan');

            $table->index(['id_pesanan', 'waktu', 'jenis_peristiwa'], 'riwayat_pesanan_waktu_peristiwa_index');
        });
    }

    public function down(): void
    {
        Schema::table('tb_riwayat_status', function (Blueprint $table) {
            $table->dropIndex('riwayat_pesanan_waktu_peristiwa_index');
            $table->dropColumn(['jenis_peristiwa', 'metadata']);
        });
    }
};
