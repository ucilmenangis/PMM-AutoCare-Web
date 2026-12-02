<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pemasok sparepart: bengkel atau toko tempat barang dibeli saat stok habis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tb_pemasok', function (Blueprint $table) {
            $table->id('id_pemasok');
            $table->string('nama', 100);
            $table->string('no_hp', 20)->nullable();
            $table->text('alamat')->nullable();
            $table->text('catatan')->nullable();
            $table->boolean('aktif')->default(true);
            $table->timestamps();

            $table->index('nama');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_pemasok');
    }
};
