<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tb_tes_akhir', function (Blueprint $table) {
            $table->id('id_tes');
            $table->foreignId('id_pesanan')->constrained('tb_pesanan', 'id_pesanan')->cascadeOnDelete();
            $table->foreignId('id_mekanik')->constrained('tb_mekanik', 'id_mekanik')->restrictOnDelete();
            $table->unsignedInteger('putaran')->default(0);
            $table->boolean('keluhan_teratasi')->default(false);
            $table->boolean('uji_jalan')->default(false);
            $table->boolean('cek_keselamatan')->default(false);
            $table->string('catatan', 255);
            $table->foreignId('dicatat_oleh')->nullable()
                ->constrained('tb_user', 'id_user')->nullOnDelete();
            $table->timestamp('waktu');
            $table->timestamps();

            // Satu putaran hanya boleh punya satu tes.
            $table->unique(['id_pesanan', 'putaran']);
            $table->index('id_mekanik');
            $table->index('waktu');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_tes_akhir');
    }
};
