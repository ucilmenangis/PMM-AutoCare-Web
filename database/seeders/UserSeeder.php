<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Email akun demo. Ditulis sekali di sini supaya MobilSeeder, PesananSeeder,
     * dan test memakai alamat yang sama.
     */
    public const EMAIL_ADMIN = 'rahmat.hidayat@pmm-automotive.com';

    public const EMAIL_PEMILIK = 'sutrisno.hadi@pmm-automotive.com';

    public const EMAIL_BUDI = 'budi.santoso@gmail.com';

    public const EMAIL_SITI = 'siti.aminah@gmail.com';

    public const EMAIL_RIAN = 'rian.pratama@gmail.com';

    public const EMAIL_AGUS = 'agus.setiawan@gmail.com';

    /**
     * Password seragam untuk semua akun demo. User model hashes it on save,
     * so demo password remains `password` for login while storage is safe.
     */
    private const PASSWORD_DEMO = 'password';

    /**
     * Akun admin & pemilik (memakai website) dan beberapa pelanggan
     * (memakai aplikasi mobile).
     */
    public function run(): void
    {
        $superuser = [
            [
                'name' => 'Rahmat Hidayat',
                'email' => self::EMAIL_ADMIN,
                'role' => User::ROLE_ADMIN,
                'no_hp' => '081311002244',
            ],
            [
                'name' => 'Sutrisno Hadi',
                'email' => self::EMAIL_PEMILIK,
                'role' => User::ROLE_PEMILIK,
                'no_hp' => '081298330077',
            ],
        ];

        foreach ($superuser as $data) {
            User::create([
                ...$data,
                'password' => self::PASSWORD_DEMO,
                'email_verified_at' => now(),
            ]);
        }

        // Pelanggan demo, kredensial dipakai untuk mencoba aplikasi mobile.
        $pelanggan = [
            ['Budi Santoso', self::EMAIL_BUDI, '081234567890', 'Jl. Melati No. 12, Bekasi 17111'],
            ['Siti Aminah', self::EMAIL_SITI, '081298765432', 'Jl. Anggrek No. 3, Depok 16411'],
            ['Rian Pratama', self::EMAIL_RIAN, '081377788899', 'Jl. Soekarno Hatta No. 88, Bandung 40286'],
            ['Agus Setiawan', self::EMAIL_AGUS, '081388899900', 'Jl. Mawar No. 17, Jakarta Timur 13410'],
        ];

        foreach ($pelanggan as [$nama, $email, $noHp, $alamat]) {
            $user = User::create([
                'name' => $nama,
                'email' => $email,
                'password' => self::PASSWORD_DEMO,
                'role' => User::ROLE_PELANGGAN,
                'no_hp' => $noHp,
                'email_verified_at' => now(),
            ]);

            $user->pelanggan()->create([
                'nama' => $nama,
                'no_hp' => $noHp,
                'alamat' => $alamat,
            ]);
        }
    }
}
