<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tb_user')) {
            return;
        }

        DB::table('tb_user')
            ->select(['id_user', 'password'])
            ->orderBy('id_user')
            ->chunkById(100, function ($users): void {
                foreach ($users as $user) {
                    // Keep recognized hashes intact; convert legacy plaintext values.
                    if (Hash::isHashed($user->password)) {
                        continue;
                    }

                    DB::table('tb_user')
                        ->where('id_user', $user->id_user)
                        ->update(['password' => Hash::make($user->password)]);
                }
            }, 'id_user');
    }

    public function down(): void
    {
        // Password hashes cannot be safely converted back to plaintext.
    }
};
