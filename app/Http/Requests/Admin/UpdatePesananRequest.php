<?php

namespace App\Http\Requests\Admin;

/**
 * Pelanggan pemilik pesanan tidak dapat diganti; pesanan untuk pelanggan
 * lain dibuat sebagai pesanan baru.
 */
class UpdatePesananRequest extends StorePesananRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->aturanRincian();
    }
}
