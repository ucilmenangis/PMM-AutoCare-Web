<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table): void {
            $table->timestamp('datang_at')->nullable();
            $table->timestamp('tidak_datang_at')->nullable();
            $table->timestamp('pengingat_hari_at')->nullable();
            $table->timestamp('pengingat_jam_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table): void {
            $table->dropColumn(['datang_at', 'tidak_datang_at', 'pengingat_hari_at', 'pengingat_jam_at']);
        });
    }
};
