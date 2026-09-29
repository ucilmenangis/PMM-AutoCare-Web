<?php

namespace App\Models;

use App\Support\WaktuBisnis;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['tanggal', 'jam_mulai', 'jam_selesai', 'kapasitas', 'terisi', 'status'])]
class SlotJadwal extends Model
{
    public const STATUS_DIBUKA = 'dibuka';

    public const STATUS_DITUTUP = 'ditutup';

    /**
     * Alasan gagal gate, dipakai pada respons SLOT_TIDAK_TERSEDIA.
     */
    public const ALASAN_DITUTUP = 'slot_ditutup';

    public const ALASAN_LEWAT = 'tanggal_lewat';

    public const ALASAN_PENUH = 'kuota_penuh';

    protected $table = 'tb_slot_jadwal';

    protected $primaryKey = 'id_slot';

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'kapasitas' => 'integer',
            'terisi' => 'integer',
        ];
    }

    /**
     * Apakah slot sudah lewat — dibanding waktu bisnis, bukan tanggal saja.
     *
     * Aturan PRD § 9 no.1: gate memakai "waktu mulai GABUNGAN lebih besar
     * ketat dari waktu bisnis". Membandingkan tanggal saja akan meloloskan
     * slot hari ini yang jamnya sudah lewat.
     */
    public function waktuMulai(): Carbon
    {
        return WaktuBisnis::gabung($this->tanggal, $this->jam_mulai);
    }

    /**
     * Waktu bisnis "sekarang" (Asia/Jakarta), sumber tunggal untuk gate.
     */
    public static function sekarang(): Carbon
    {
        return WaktuBisnis::sekarang();
    }

    /**
     * Gate ketersediaan slot (konsep_api.md § 1.4).
     *
     * Scope ini adalah SATU-SATUNYA sumber aturan gate, dipakai bersama oleh
     * endpoint baca (GET /slot) dan validasi booking (POST /pesanan) supaya
     * keduanya tidak pernah berbeda.
     *
     * Perbandingan memakai tanggal+jam GABUNGAN terhadap waktu bisnis:
     *
     *   tanggal > hari_ini                       → semua slot hari berikutnya
     *   tanggal = hari_ini AND jam_mulai > jam   → slot hari ini yang belum lewat
     *
     * `whereDate()` dipakai untuk bagian tanggal karena tiap driver menyimpan
     * kolom DATE dengan cara berbeda — MySQL `2026-09-27`, SQLite
     * `2026-09-27 00:00:00`. Perbandingan string mentah akan salah di SQLite:
     * `'2026-09-27 00:00:00' > '2026-09-27'` bernilai BENAR, sehingga slot
     * hari ini lolos seolah-olah berada di hari berikutnya.
     *
     * Cabang kedua inilah yang menutup slot hari ini yang jamnya sudah lewat,
     * sesuai aturan PRD § 9 no.1 ("waktu mulai gabungan lebih besar ketat").
     */
    public function scopeTersedia(Builder $query): Builder
    {
        $sekarang = WaktuBisnis::sekarang();
        $hariIni = $sekarang->toDateString();

        return $query->where('status', self::STATUS_DIBUKA)
            ->where(function (Builder $q) use ($sekarang, $hariIni) {
                $q->whereDate('tanggal', '>', $hariIni)
                    ->orWhere(function (Builder $sub) use ($sekarang, $hariIni) {
                        $sub->whereDate('tanggal', $hariIni)
                            ->where('jam_mulai', '>', $sekarang->format('H:i:s'));
                    });
            })
            ->whereColumn('terisi', '<', 'kapasitas')
            ->where('terisi', '<', self::jumlahMekanikAktif());
    }

    public function scopeUrut(Builder $query): Builder
    {
        return $query->orderBy('tanggal')->orderBy('jam_mulai');
    }

    /**
     * Tentukan alasan kegagalan gate, atau null bila slot tersedia.
     *
     * Urutan pengecekan mengikuti konsep_api.md § 1.4 (status, lalu tanggal,
     * lalu kuota) agar `alasan` yang dikembalikan konsisten.
     */
    public function alasanTidakTersedia(): ?string
    {
        if ($this->status !== self::STATUS_DIBUKA) {
            return self::ALASAN_DITUTUP;
        }

        // Bandingkan waktu mulai GABUNGAN terhadap waktu bisnis, bukan
        // tanggal saja — slot hari ini yang jamnya sudah lewat juga lewat.
        if ($this->waktuMulai()->lessThanOrEqualTo(self::sekarang())) {
            return self::ALASAN_LEWAT;
        }

        if ($this->terisi >= $this->kapasitasEfektif()) {
            return self::ALASAN_PENUH;
        }

        return null;
    }

    /**
     * Apakah slot ini lolos gate ketersediaan.
     *
     * Sengaja tidak dinamai `tersedia()` agar tidak bentrok dengan
     * pemanggilan statis `SlotJadwal::tersedia()` (scopeTersedia).
     */
    public function lolosGate(): bool
    {
        return $this->alasanTidakTersedia() === null;
    }

    public function getSisaKuotaAttribute(): int
    {
        return max(0, $this->kapasitasEfektif() - $this->terisi);
    }

    /**
     * Kuota yang benar-benar bisa dipakai: tidak melebihi jumlah mekanik aktif
     * saat ini, walaupun kapasitas slot disimpan lebih besar ketika dibuat.
     */
    public function kapasitasEfektif(): int
    {
        return min((int) $this->kapasitas, self::jumlahMekanikAktif());
    }

    /**
     * Minimal 1, sama dengan batas kuota saat slot dibuat, agar bengkel tanpa
     * data mekanik tetap bisa menerima booking.
     */
    public static function jumlahMekanikAktif(): int
    {
        return max(1, Mekanik::where('aktif', true)->count());
    }

    public function pesanan(): HasMany
    {
        return $this->hasMany(Pesanan::class, 'id_slot', 'id_slot');
    }
}
