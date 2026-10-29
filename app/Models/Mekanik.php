<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['nama', 'spesialis', 'no_hp', 'aktif'])]
class Mekanik extends Model
{
    use SoftDeletes;

    /**
     * Mekanik tidak memiliki akun login — seluruh input atas namanya
     * dicatat oleh admin (lihat kolom dicatat_oleh pada tb_pengerjaan).
     *
     * Soft delete dipakai agar mekanik yang sudah resign dapat dihapus dari
     * daftar aktif tanpa menghilangkan namanya dari riwayat pengerjaan dan
     * nota pelanggan yang pernah dikerjakan.
     */
    protected $table = 'tb_mekanik';

    protected $primaryKey = 'id_mekanik';

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
        ];
    }

    /**
     * Normalkan nama untuk perbandingan duplikat.
     * Dipakai validasi form (StoreMekanikRequest/UpdateMekanikRequest):
     *
     * Pencegahan duplikat dilakukan di lapisan validasi, bukan lewat kolom
     * tambahan di database.
     */
    public static function normalkanNama(?string $nama): string
    {
        return mb_strtolower(trim((string) $nama), 'UTF-8');
    }

    public function pengerjaan(): HasMany
    {
        return $this->hasMany(Pengerjaan::class, 'id_mekanik', 'id_mekanik');
    }

    /**
     * Jumlah penugasan yang masih berjalan (pesanan sudah diterima tetapi
     * belum selesai/ditolak).
     *
     * Dipakai untuk menolak penghapusan mekanik yang sedang bertugas.
     */
    public function jumlahTugasBerjalan(): int
    {
        return $this->pengerjaan()->tugasBerjalan()->count();
    }

    /** Sudah memegang pesanan aktif lain pada slot yang sama. */
    public function bertugasDiSlot(int $idSlot): bool
    {
        return $this->pengerjaan()
            ->whereHas('pesanan', fn ($q) => $q
                ->where('id_slot', $idSlot)
                ->whereIn('status', [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN]))
            ->exists();
    }

    /** Pesanan lain yang sedang dikerjakan mekanik ini, bila ada. */
    public function pesananDikerjakanSelain(Pesanan $pesanan): ?Pesanan
    {
        return Pesanan::where('status', Pesanan::STATUS_DIKERJAKAN)
            ->whereKeyNot($pesanan->id_pesanan)
            ->whereHas('pengerjaan', fn ($q) => $q->where('id_mekanik', $this->id_mekanik))
            ->first();
    }
}
