<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table): void {
            $table->enum('status', ['menunggu', 'diterima', 'ditolak', 'dikerjakan', 'siap_dicek', 'selesai', 'dibatalkan'])->default('menunggu')->change();
            $table->timestamp('siap_dicek_at')->nullable();
            $table->unsignedInteger('servis_ulang')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table): void {
            $table->dropColumn(['siap_dicek_at', 'servis_ulang']);
            $table->enum('status', ['menunggu', 'diterima', 'ditolak', 'dikerjakan', 'selesai', 'dibatalkan'])->default('menunggu')->change();
        });
    }
};
