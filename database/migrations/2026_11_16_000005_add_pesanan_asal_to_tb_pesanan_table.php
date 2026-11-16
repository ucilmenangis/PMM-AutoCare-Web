<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table): void {
            $table->foreignId('id_pesanan_asal')->nullable()->constrained('tb_pesanan', 'id_pesanan')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('id_pesanan_asal');
        });
    }
};
