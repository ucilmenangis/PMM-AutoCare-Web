<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE tb_metode_bayar MODIFY jenis ENUM('transfer','tunai','garansi') NOT NULL DEFAULT 'transfer'");

            return;
        }

        Schema::table('tb_metode_bayar', function (Blueprint $table) {
            $table->enum('jenis', ['transfer', 'tunai', 'garansi'])->default('transfer')->change();
        });
    }

    public function down(): void
    {
        DB::table('tb_metode_bayar')->where('jenis', 'garansi')->delete();

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE tb_metode_bayar MODIFY jenis ENUM('transfer','tunai') NOT NULL DEFAULT 'transfer'");

            return;
        }

        Schema::table('tb_metode_bayar', function (Blueprint $table) {
            $table->enum('jenis', ['transfer', 'tunai'])->default('transfer')->change();
        });
    }
};
