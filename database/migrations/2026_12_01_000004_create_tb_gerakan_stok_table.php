<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kartu stok: satu baris untuk setiap perubahan stok sparepart.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tb_gerakan_stok', function (Blueprint $table) {
            $table->id('id_gerakan');
            // Riwayat ikut terhapus bila sparepart dihapus; hapus sparepart sendiri
            // sudah dijaga di controller (tidak boleh bila pernah dipakai/pembelian).
            $table->foreignId('id_sparepart')
                ->constrained('tb_sparepart', 'id_sparepart')
                ->cascadeOnDelete();
            $table->enum('jenis', ['masuk', 'keluar', 'koreksi']);
            $table->unsignedInteger('jumlah');
            $table->unsignedInteger('stok_sebelum');
            $table->unsignedInteger('stok_sesudah');
            $table->string('sumber', 20);
            $table->unsignedBigInteger('id_sumber')->nullable();
            $table->string('keterangan', 255)->nullable();
            $table->foreignId('dicatat_oleh')
                ->nullable()
                ->constrained('tb_user', 'id_user')
                ->nullOnDelete();
            $table->dateTime('waktu');
            $table->timestamps();

            $table->index(['id_sparepart', 'waktu']);
            $table->index(['sumber', 'id_sumber']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_gerakan_stok');
    }
};
