<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kode verifikasi email (PRD_VERIFIKASI_OTP_EMAIL.md § 4). Satu baris = satu
 * pengiriman kode; batas kirim dan kuota harian dihitung dari tabel ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tb_otp_email', function (Blueprint $table) {
            $table->bigIncrements('id_otp');
            // Null saat keperluan `daftar` dikirim sebelum akun dipakai login.
            $table->unsignedBigInteger('id_user')->nullable()->index();
            $table->string('email', 150)->index();
            $table->enum('keperluan', ['daftar', 'reset_password', 'ganti_email']);
            // Hash kode; kode asli tidak pernah disimpan maupun dikembalikan API.
            $table->string('kode_hash', 255);
            $table->timestamp('kedaluwarsa_at');
            $table->unsignedTinyInteger('percobaan')->default(0);
            $table->timestamp('terpakai_at')->nullable();
            // Nullable agar command/CLI tanpa IP tidak gagal; pengisian normal selalu dari request.
            $table->string('diminta_ip', 45)->nullable()->index();
            $table->timestamps();

            $table->index(['email', 'keperluan', 'terpakai_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_otp_email');
    }
};
