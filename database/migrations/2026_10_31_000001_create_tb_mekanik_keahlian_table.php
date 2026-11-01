<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tb_mekanik_keahlian', function (Blueprint $table) {
            $table->id('id_mekanik_keahlian');
            $table->unsignedBigInteger('id_mekanik');
            $table->string('keahlian', 50);
            $table->timestamps();

            $table->foreign('id_mekanik')->references('id_mekanik')->on('tb_mekanik')->cascadeOnDelete();
            $table->unique(['id_mekanik', 'keahlian']);
            $table->index('keahlian');
        });

        // Salin spesialis lama jadi keahlian, sekaligus untuk semua mekanik.
        DB::statement("
            INSERT INTO tb_mekanik_keahlian (id_mekanik, keahlian, created_at, updated_at)
            SELECT id_mekanik, LOWER(TRIM(spesialis)), CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            FROM tb_mekanik
            WHERE spesialis IS NOT NULL AND TRIM(spesialis) <> ''
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_mekanik_keahlian');
    }
};
