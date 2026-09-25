<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Perluasan notifikasi untuk peristiwa deadline (PRD fitur deadline § 5.3).
     *
     * `dedupe_key` adalah kunci idempotensi: scheduler boleh berjalan berulang,
     * tetapi satu peristiwa per versi deadline hanya menghasilkan satu notifikasi.
     *
     * Kolom `dibaca` (boolean) DIPERTAHANKAN agar endpoint mobile existing dan
     * app versi lama tetap berfungsi; `dibaca_at` menambah presisi waktu.
     */
    public function up(): void
    {
        Schema::table('tb_notifikasi', function (Blueprint $table) {
            // deadline_warning | deadline_overdue | deadline_rescheduled
            $table->string('jenis', 30)->nullable()->after('judul');
            // Format: pesanan-{id}-v{versi}-{event}; unik agar tidak ganda.
            $table->string('dedupe_key', 120)->nullable()->unique()->after('jenis');
            // Payload tambahan untuk mobile (mis. deadline_version, state).
            $table->json('data')->nullable()->after('pesan');
            $table->dateTime('dibaca_at')->nullable()->after('dibaca');
        });
    }

    public function down(): void
    {
        Schema::table('tb_notifikasi', function (Blueprint $table) {
            $table->dropUnique(['dedupe_key']);
            $table->dropColumn(['jenis', 'dedupe_key', 'data', 'dibaca_at']);
        });
    }
};
