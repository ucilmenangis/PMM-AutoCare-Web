<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nota pembelian sparepart ke pemasok; stok bertambah saat nota disimpan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tb_pembelian', function (Blueprint $table) {
            $table->id('id_pembelian');
            $table->string('kode_pembelian', 30)->unique();
            $table->foreignId('id_pemasok')
                ->constrained('tb_pemasok', 'id_pemasok')
                ->restrictOnDelete();
            $table->date('tanggal');
            $table->enum('status_bayar', ['tunai', 'utang'])->default('tunai');
            $table->date('jatuh_tempo')->nullable();
            $table->dateTime('dibayar_at')->nullable();
            $table->decimal('total', 12, 2)->default(0);
            $table->foreignId('dicatat_oleh')
                ->nullable()
                ->constrained('tb_user', 'id_user')
                ->nullOnDelete();
            $table->text('catatan')->nullable();
            $table->dateTime('dibatalkan_at')->nullable();
            $table->text('alasan_batal')->nullable();
            $table->timestamps();

            $table->index('tanggal');
            $table->index('id_pemasok');
            $table->index(['status_bayar', 'jatuh_tempo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_pembelian');
    }
};
