<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table): void {
            $table->timestamp('batas_ambil_at')->nullable();
            $table->unsignedInteger('hari_inap')->default(0);
            $table->decimal('denda_inap', 12, 2)->default(0);
            $table->timestamp('pengingat_ambil_1_at')->nullable();
            $table->timestamp('pengingat_ambil_2_at')->nullable();
            $table->timestamp('pengingat_biaya_inap_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table): void {
            $table->dropColumn(['batas_ambil_at', 'hari_inap', 'denda_inap', 'pengingat_ambil_1_at', 'pengingat_ambil_2_at', 'pengingat_biaya_inap_at']);
        });
    }
};
