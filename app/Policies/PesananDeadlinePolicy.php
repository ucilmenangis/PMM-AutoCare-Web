<?php

namespace App\Policies;

use App\Models\Pesanan;
use App\Models\User;

/**
 * Otorisasi deadline servis: aktor dari auth context, hanya admin yang boleh mengubah,
 * pemilik read-only, pelanggan hanya melihat pesanannya sendiri.
 */
class PesananDeadlinePolicy
{
    /** Menetapkan deadline pertama. */
    public function setDeadline(User $user, Pesanan $pesanan): bool
    {
        return $this->admin($user);
    }

    /** Menjadwalkan ulang deadline. */
    public function reschedule(User $user, Pesanan $pesanan): bool
    {
        return $this->admin($user);
    }

    /**
     * Melihat deadline & riwayat versinya; admin/pemilik boleh semua,
     * pelanggan hanya pesanannya sendiri.
     */
    public function lihat(User $user, Pesanan $pesanan): bool
    {
        if (in_array($user->role, [User::ROLE_ADMIN, User::ROLE_PEMILIK], true)) {
            return true;
        }

        $pelanggan = $user->pelanggan;

        return $pelanggan !== null
            && $pesanan->id_pelanggan === $pelanggan->id_pelanggan;
    }

    /**
     * Mengubah deadline hanya untuk admin operasional; pemilik sengaja tidak
     * diikutkan (least-privilege).
     */
    private function admin(User $user): bool
    {
        return $user->role === User::ROLE_ADMIN;
    }
}
