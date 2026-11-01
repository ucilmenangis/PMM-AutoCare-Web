<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_mekanik', function (Blueprint $table) {
            $table->dropColumn('spesialis');
        });
    }

    public function down(): void
    {
        // Kolom lama dibuat nullable karena tabel sudah berisi data.
        Schema::table('tb_mekanik', function (Blueprint $table) {
            $table->string('spesialis', 50)->nullable();
        });

        // Kembalikan keahlian pertama setiap mekanik ke kolom lama.
        DB::statement('
            UPDATE tb_mekanik
            SET spesialis = (
                SELECT keahlian FROM tb_mekanik_keahlian
                WHERE tb_mekanik_keahlian.id_mekanik = tb_mekanik.id_mekanik
                ORDER BY id_mekanik_keahlian
                LIMIT 1
            )
        ');
    }
};
