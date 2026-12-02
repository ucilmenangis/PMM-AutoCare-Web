<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Baris item pada satu nota pembelian, beserta stok sebelum dan sesudah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tb_pembelian_detail', function (Blueprint $table) {
            $table->id('id_detail_beli');
            $table->foreignId('id_pembelian')
                ->constrained('tb_pembelian', 'id_pembelian')
                ->cascadeOnDelete();
            $table->foreignId('id_sparepart')
                ->constrained('tb_sparepart', 'id_sparepart')
                ->restrictOnDelete();
            $table->unsignedSmallInteger('jumlah');
            $table->decimal('harga_beli', 12, 2);
            $table->decimal('subtotal', 12, 2);
            $table->unsignedInteger('stok_sebelum');
            $table->unsignedInteger('stok_sesudah');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_pembelian_detail');
    }
};
