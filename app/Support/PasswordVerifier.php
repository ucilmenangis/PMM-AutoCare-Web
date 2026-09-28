<?php

namespace App\Support;

use Illuminate\Support\Facades\Hash;

class PasswordVerifier
{
    public static function check(string $plainText, string $hashedPassword): bool
    {
        $algorithm = Hash::info($hashedPassword)['algoName'] ?? null;

        return match ($algorithm) {
            'bcrypt' => Hash::driver('bcrypt')->check($plainText, $hashedPassword),
            'argon2id' => Hash::driver('argon2id')->check($plainText, $hashedPassword),
            'argon2i' => Hash::driver('argon')->check($plainText, $hashedPassword),
            default => false,
        };

    }
}
