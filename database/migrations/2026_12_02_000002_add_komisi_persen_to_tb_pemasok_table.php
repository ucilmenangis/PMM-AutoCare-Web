<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Persen komisi yang diterima bengkel dari pemasok atas pembelian.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_pemasok', function (Blueprint $table) {
            $table->decimal('komisi_persen', 5, 2)->default(0)->after('nama');
        });
    }

    public function down(): void
    {
        Schema::table('tb_pemasok', function (Blueprint $table) {
            $table->dropColumn('komisi_persen');
        });
    }
};
