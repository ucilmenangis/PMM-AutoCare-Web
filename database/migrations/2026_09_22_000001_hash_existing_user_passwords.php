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
                    // Preserve recognized hashes; values shaped like hashes are inherently ambiguous and never receive plaintext-login fallback.
                    if (Hash::isHashed($user->password)) {
                        continue;
                    }

                    $driver = 'bcrypt';

                    if (strlen($user->password) > 72) {
                        $algorithms = password_algos();

                        if (in_array('argon2id', $algorithms, true)) {
                            $driver = 'argon2id';
                        } elseif (in_array('argon2i', $algorithms, true)) {
                            $driver = 'argon';
                        } else {
                            throw new RuntimeException('Cannot safely hash a legacy password longer than 72 bytes: Argon2 is unavailable.');
                        }
                    }

                    DB::table('tb_user')
                        ->where('id_user', $user->id_user)
                        ->update(['password' => Hash::driver($driver)->make($user->password)]);
                }
            }, 'id_user');
    }

    public function down(): void
    {
        // Password hashes cannot be safely converted back to plaintext.
    }
};
