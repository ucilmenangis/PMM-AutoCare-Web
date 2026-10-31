<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jejak pindah pemilik mobil bekas: siapa memindahkan, dari siapa ke siapa,
     * dan alasannya. Pesanan lama tetap milik pemilik lama.
     */
    public function up(): void
    {
        Schema::create('tb_pemindahan_mobil', function (Blueprint $table) {
            $table->id('id_pemindahan');
            $table->foreignId('id_mobil')->constrained('tb_mobil', 'id_mobil')->cascadeOnDelete();
            $table->foreignId('id_pelanggan_lama')->constrained('tb_pelanggan', 'id_pelanggan')->restrictOnDelete();
            $table->foreignId('id_pelanggan_baru')->constrained('tb_pelanggan', 'id_pelanggan')->restrictOnDelete();
            $table->string('alasan', 255);
            $table->foreignId('dipindah_oleh')->nullable()->constrained('tb_user', 'id_user')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_pemindahan_mobil');
    }
};
