<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris keahlian milik mekanik; satu mekanik bisa punya beberapa baris,
 * jadi keahlian tidak disimpan di tabel mekanik.
 */
#[Fillable(['id_mekanik', 'keahlian'])]
class MekanikKeahlian extends Model
{
    protected $table = 'tb_mekanik_keahlian';

    protected $primaryKey = 'id_mekanik_keahlian';

    public function mekanik(): BelongsTo
    {
        return $this->belongsTo(Mekanik::class, 'id_mekanik', 'id_mekanik');
    }
}
