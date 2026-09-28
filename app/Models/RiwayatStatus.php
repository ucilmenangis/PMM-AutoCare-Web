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

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'id_pesanan', 'id_pesanan');
    }

    public function diubahOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diubah_oleh', 'id_user');
    }
}
