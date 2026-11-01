<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['nama', 'no_hp', 'aktif'])]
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

    /** Urutan tetap: keahlian pertama = yang paling dulu dicatat. */
    public function keahlian(): HasMany
    {
        return $this->hasMany(MekanikKeahlian::class, 'id_mekanik', 'id_mekanik')
            ->orderBy('id_mekanik_keahlian');
    }

    /** Label tampilan keahlian, misalnya "Mesin, Kelistrikan". */
    public function labelKeahlian(): string
    {
        return $this->keahlian->pluck('keahlian')->map(fn (string $k): string => ucfirst($k))->join(', ');
    }

    /**
     * Buat mekanik sekaligus keahliannya. Dipakai seeder dan test
     * agar tidak menulis dua langkah di setiap tempat.
     *
     * @param  array<string, mixed>  $data
     * @param  string|array<int, string>  $keahlian
     */
    public static function buat(array $data, string|array $keahlian): self
    {
        $mekanik = self::create($data);
        $mekanik->keahlian()->createMany(
            collect((array) $keahlian)->map(fn (string $nilai): array => ['keahlian' => $nilai])->all()
        );

        return $mekanik;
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
}
