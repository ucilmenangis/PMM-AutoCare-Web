<?php

namespace App\Policies;

use App\Models\Pesanan;
use App\Models\User;

/**
 * Otorisasi deadline servis (PRD fitur deadline § 8.1).
 *
 * Prinsip yang dijaga:
 * - Aktor diambil dari auth context, BUKAN dari ID di request.
 * - Hanya admin operasional yang boleh mengubah deadline (keputusan PO no.4);
 *   pemilik bersifat read-only.
 * - Pelanggan hanya boleh MELIHAT deadline pesanannya sendiri.
 */
class PesananDeadlinePolicy
{
    /**
     * Menetapkan deadline pertama.
     */
    public function setDeadline(User $user, Pesanan $pesanan): bool
    {
        return $this->admin($user);
    }

    /**
     * Menjadwalkan ulang deadline.
     */
    public function reschedule(User $user, Pesanan $pesanan): bool
    {
        return $this->admin($user);
    }

    /**
     * Melihat deadline & riwayat versinya.
     *
     * Admin dan pemilik boleh melihat semua; pelanggan hanya pesanannya sendiri.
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
     * Mengubah deadline hanya untuk admin operasional.
     *
     * Pemilik sengaja TIDAK diikutkan — default least-privilege PRD § 8.3.
     */
    private function admin(User $user): bool
    {
        return $user->role === User::ROLE_ADMIN;
    }
}
