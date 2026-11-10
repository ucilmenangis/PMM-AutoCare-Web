<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Salinan plat, merk, dan tipe mobil saat servis, supaya nota dan riwayat
     * lama tidak ikut berubah bila pelanggan kemudian mengubah data mobilnya.
     */
    public function up(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table) {
            $table->string('plat_nomor', 20)->nullable()->after('id_mobil');
            $table->string('merk', 50)->nullable()->after('plat_nomor');
            $table->string('tipe', 50)->nullable()->after('merk');
        });

        // Pesanan lama diisi dari data mobil sekarang (satu-satunya data yang ada).
        DB::table('tb_pesanan')->orderBy('id_pesanan')->each(function (object $pesanan): void {
            $mobil = DB::table('tb_mobil')->where('id_mobil', $pesanan->id_mobil)->first();
            if ($mobil !== null) {
                DB::table('tb_pesanan')->where('id_pesanan', $pesanan->id_pesanan)->update([
                    'plat_nomor' => $mobil->plat_nomor,
                    'merk' => $mobil->merk,
                    'tipe' => $mobil->tipe,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('tb_pesanan', function (Blueprint $table) {
            $table->dropColumn(['plat_nomor', 'merk', 'tipe']);
        });
    }
};
