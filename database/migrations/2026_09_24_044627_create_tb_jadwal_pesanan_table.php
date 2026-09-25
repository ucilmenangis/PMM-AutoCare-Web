<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Riwayat versi deadline servis (PRD fitur deadline § 5.2).
     *
     * Setiap penetapan/reschedule membuat SATU baris versi baru. Versi lama
     * TIDAK dihapus — hanya ditutup lewat `berlaku_sampai_at` — sehingga
     * riwayat deadline dapat diaudit dan notifikasi versi lama tidak terulang.
     */
    public function up(): void
    {
        Schema::create('tb_jadwal_pesanan', function (Blueprint $table) {
            $table->id('id_jadwal');
            $table->foreignId('id_pesanan')
                ->constrained('tb_pesanan', 'id_pesanan')
                ->cascadeOnDelete();

            // Nomor versi monoton per pesanan, mulai dari 1.
            $table->unsignedInteger('versi');

            $table->dateTime('target_selesai_at');
            $table->unsignedInteger('red_threshold_minutes');

            // Rentang berlaku versi ini; null pada berlaku_sampai_at = aktif.
            $table->dateTime('berlaku_mulai_at');
            $table->dateTime('berlaku_sampai_at')->nullable();

            $table->string('jenis_perubahan', 30)->default('initial');
            $table->text('alasan')->nullable();

            // Kunci idempotensi dari klien; mencegah reschedule ganda saat retry.
            $table->string('idempotency_key', 100)->nullable();

            // Actor pencatat; null bila perubahan berasal dari sistem.
            $table->foreignId('dibuat_oleh')
                ->nullable()
                ->constrained('tb_user', 'id_user')
                ->nullOnDelete();

            $table->timestamps();

            // Satu pesanan tidak boleh punya dua baris dengan versi sama.
            $table->unique(['id_pesanan', 'versi']);
            // Kunci idempotensi unik per pesanan, bila diisi.
            $table->unique(['id_pesanan', 'idempotency_key']);
            // Mempercepat pencarian versi aktif.
            $table->index(['id_pesanan', 'berlaku_sampai_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_jadwal_pesanan');
    }
};
