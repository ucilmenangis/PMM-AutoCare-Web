<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email baru yang menunggu verifikasi. `tb_user.email` tetap dipakai sampai
 * kode ke alamat baru terbukti benar (PRD_VERIFIKASI_OTP_EMAIL.md § 3.4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_user', function (Blueprint $table) {
            $table->string('email_baru', 150)->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('tb_user', function (Blueprint $table) {
            $table->dropColumn('email_baru');
        });
    }
};
