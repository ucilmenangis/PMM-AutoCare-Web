<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['id_pesanan', 'status', 'jenis_peristiwa', 'keterangan', 'metadata', 'diubah_oleh', 'waktu'])]
class RiwayatStatus extends Model
{
    /** Peristiwa domain deadline yang boleh muncul di timeline (PRD § 7.2). */
    public const PERISTIWA_STATUS = 'status_changed';

    public const PERISTIWA_DEADLINE_SET = 'deadline_set';

    public const PERISTIWA_DEADLINE_RESCHEDULED = 'deadline_rescheduled';

    public const PERISTIWA_DEADLINE_WARNING = 'deadline_warning';

    public const PERISTIWA_DEADLINE_OVERDUE = 'deadline_overdue';

    public const PERISTIWA_PESANAN_DIUBAH = 'pesanan_diubah';

    /** Catatan pembayaran yang salah dibatalkan admin; data lama ada di metadata. */
    public const PERISTIWA_PEMBAYARAN_DIBATALKAN = 'pembayaran_dibatalkan';

    public const PERISTIWA_TES_AKHIR = 'tes_akhir';

    public const PERISTIWA_BERHENTI = 'berhenti';

    public const PERISTIWA_BUKAN_GARANSI = 'bukan_garansi';

    /** Jejak audit setiap perubahan status pesanan. */
    protected $table = 'tb_riwayat_status';

    protected $primaryKey = 'id_riwayat';

    protected function casts(): array
    {
        return [
            'waktu' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /** Judul baris timeline: nama status untuk perubahan status, nama peristiwa untuk yang lain. */
    public function judul(): string
    {
        return match ($this->jenis_peristiwa) {
            self::PERISTIWA_DEADLINE_SET => 'Deadline Ditetapkan',
            self::PERISTIWA_DEADLINE_RESCHEDULED => 'Deadline Dijadwalkan Ulang',
            self::PERISTIWA_DEADLINE_WARNING => 'Mendekati Deadline',
            self::PERISTIWA_DEADLINE_OVERDUE => 'Melewati Deadline',
            self::PERISTIWA_PESANAN_DIUBAH => 'Pesanan Diubah',
            'mobil_datang' => 'Mobil Datang',
            'tidak_datang' => 'Tidak Datang',
            'servis_ulang' => 'Servis Ulang',
            self::PERISTIWA_TES_AKHIR => 'Dites Mekanik',
            self::PERISTIWA_BERHENTI => 'Selesai dengan Catatan',
            self::PERISTIWA_BUKAN_GARANSI => 'Bukan Garansi',
            self::PERISTIWA_PEMBAYARAN_DIBATALKAN => 'Pembayaran Dibatalkan',
            default => $this->status === Pesanan::STATUS_SIAP_DICEK ? 'Siap Dicek' : ucfirst($this->status),
        };
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'id_pesanan', 'id_pesanan');
    }

    public function diubahOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diubah_oleh', 'id_user');
    }
}
