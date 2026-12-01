<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'email_baru', 'email_verified_at', 'password', 'role', 'no_hp'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_PELANGGAN = 'pelanggan';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_PEMILIK = 'pemilik';

    protected $table = 'tb_user';

    protected $primaryKey = 'id_user';

    /**
     * Password di hash otomatis, termasuk data factory dan seeder.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function pelanggan(): HasOne
    {
        return $this->hasOne(Pelanggan::class, 'id_user', 'id_user');
    }

    public function isPelanggan(): bool
    {
        return $this->role === self::ROLE_PELANGGAN;
    }

    /**
     * Email dianggap terverifikasi bila `email_verified_at` sudah terisi.
     * Akun lama (seeder, admin, pemilik) sudah terisi; hanya akun baru lewat
     * alur OTP yang bisa null.
     */
    public function emailTerverifikasi(): bool
    {
        return $this->email_verified_at !== null;
    }
}
