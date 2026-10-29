<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satu mobil bisa dikerjakan sampai 3 mekanik: satu penanggung jawab, sisanya pembantu.
     * Baris lama otomatis penanggung jawab; `dilepas_at` diisi saat pembantu ditarik di tengah pengerjaan.
     */
    public function up(): void
    {
        Schema::table('tb_pengerjaan', function (Blueprint $table) {
            $table->enum('peran', ['penanggung_jawab', 'pembantu'])
                ->default('penanggung_jawab')
                ->after('id_mekanik');
            $table->dateTime('dilepas_at')->nullable()->after('waktu_selesai');
        });
    }

    public function down(): void
    {
        Schema::table('tb_pengerjaan', function (Blueprint $table) {
            $table->dropColumn(['peran', 'dilepas_at']);
        });
    }
};
