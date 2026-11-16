<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table): void {
            $table->timestamp('dimaafkan_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table): void {
            $table->dropColumn('dimaafkan_at');
        });
    }
};
