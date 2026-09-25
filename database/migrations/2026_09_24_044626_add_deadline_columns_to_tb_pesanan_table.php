<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Snapshot deadline servis aktif pada pesanan (PRD fitur deadline § 5.1).
     *
     * Kolom ini menyimpan VERSI AKTIF saja. Seluruh riwayat versi tersimpan
     * di tb_jadwal_pesanan. `remaining_seconds` dan `red_threshold_at` sengaja
     * TIDAK disimpan karena keduanya mudah stale dan bisa dihitung saat baca.
     */
    public function up(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table) {
            // Target penyelesaian yang dijanjikan; disimpan UTC.
            $table->dateTime('target_selesai_at')->nullable()->after('waktu_pesan');
            // Ambang merah versi aktif: warning muncul pada target - threshold.
            $table->unsignedInteger('red_threshold_minutes')->nullable()->after('target_selesai_at');
            // 0 = belum pernah ditetapkan; naik 1 setiap set/reschedule.
            $table->unsignedInteger('deadline_version')->default(0)->after('red_threshold_minutes');
            // Penanda materialisasi oleh scheduler; state sebenarnya tetap
            // dihitung dari server_now, bukan dari kolom ini.
            $table->dateTime('overdue_detected_at')->nullable()->after('deadline_version');

            // Dipakai filter dashboard admin dan query batch scheduler.
            $table->index(['status', 'target_selesai_at']);
        });
    }

    public function down(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table) {
            $table->dropIndex(['status', 'target_selesai_at']);
            $table->dropColumn([
                'target_selesai_at',
                'red_threshold_minutes',
                'deadline_version',
                'overdue_detected_at',
            ]);
        });
    }
};
