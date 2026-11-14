<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kunci idempotensi hanya diisi endpoint API admin yang dihapus 14 November 2026
     * (aplikasi khusus pelanggan); panel web cukup memakai versi deadline.
     */
    public function up(): void
    {
        Schema::table('tb_jadwal_pesanan', function (Blueprint $table) {
            $table->dropUnique(['id_pesanan', 'idempotency_key']);
            $table->dropColumn('idempotency_key');
        });
    }

    public function down(): void
    {
        Schema::table('tb_jadwal_pesanan', function (Blueprint $table) {
            $table->string('idempotency_key', 100)->nullable()->after('alasan');
            $table->unique(['id_pesanan', 'idempotency_key']);
        });
    }
};
