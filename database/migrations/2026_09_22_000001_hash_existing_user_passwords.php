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
                    // password_get_info recognizes bcrypt/Argon hashes; only
                    // legacy plaintext values are converted.
                    if (password_get_info($user->password)['algo'] !== 0) {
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
