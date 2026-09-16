<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nama', 'spesialis', 'no_hp', 'aktif'])]
class Mekanik extends Model
{
    /**
     * Mekanik tidak memiliki akun login — seluruh input atas namanya
     * dicatat oleh admin (lihat kolom dicatat_oleh pada tb_pengerjaan).
     */
    protected $table = 'tb_mekanik';

    protected $primaryKey = 'id_mekanik';

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
        ];
    }

    public function pengerjaan(): HasMany
    {
        return $this->hasMany(Pengerjaan::class, 'id_mekanik', 'id_mekanik');
    }
}
