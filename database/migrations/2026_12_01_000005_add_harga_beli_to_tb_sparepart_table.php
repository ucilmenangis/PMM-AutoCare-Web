<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Harga beli rata-rata sparepart untuk nilai persediaan modal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_sparepart', function (Blueprint $table) {
            $table->decimal('harga_beli', 12, 2)->default(0)->after('harga');
        });
    }

    public function down(): void
    {
        Schema::table('tb_sparepart', function (Blueprint $table) {
            $table->dropColumn('harga_beli');
        });
    }
};
