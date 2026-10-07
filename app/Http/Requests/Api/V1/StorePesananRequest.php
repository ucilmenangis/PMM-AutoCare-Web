<?php

namespace App\Http\Requests\Api\V1;

use App\Support\ValidasiNama;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi permintaan booking (konsep_api.md § 6.1).
 *
 * Hanya memeriksa bentuk & keberadaan data. Seluruh aturan gate slot,
 * kepemilikan mobil, dan perhitungan biaya divalidasi ulang di service
 * di dalam satu transaksi, karena data bisa berubah sejak app memuatnya.
 */
class StorePesananRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Keluhan dirapikan dulu agar spasi ganda tidak menghitung panjang teks. */
    protected function prepareForValidation(): void
    {
        $this->merge(['keluhan' => ValidasiNama::rapikan($this->input('keluhan'))]);
    }

    public function rules(): array
    {
        return [
            'id_mobil' => ['required', 'integer', 'min:1', 'exists:tb_mobil,id_mobil'],
            'id_slot' => ['required', 'integer', 'min:1', 'exists:tb_slot_jadwal,id_slot'],
            // Keluhan hanya boleh huruf, angka, spasi, dan tanda baca wajar —
            // simbol seperti < > # $ % @ ditolak agar data tetap bersih.
            'keluhan' => [
                'required', 'string', 'min:10', 'max:2000',
                'regex:'.ValidasiNama::POLA,
            ],
            // Plafon 20 baris: tiap baris memicu query exists, jadi jumlah
            // tak terbatas membuka beban CPU yang tidak perlu.
            'detail_layanan' => ['nullable', 'array', 'max:20'],
            'detail_layanan.*.id_layanan' => [
                'required', 'integer', 'min:1', 'distinct',
                Rule::exists('tb_jenis_layanan', 'id_layanan')->where('aktif', true),
            ],
            'detail_layanan.*.jumlah' => ['required', 'integer', 'min:1', 'max:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_mobil.exists' => 'Mobil yang dipilih tidak ditemukan.',
            'keluhan.required' => 'Keluhan kendaraan wajib diisi.',
            'keluhan.min' => 'Keluhan minimal :min karakter.',
            'keluhan.max' => 'Keluhan maksimal :max karakter.',
            'keluhan.regex' => 'Keluhan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
            'detail_layanan.max' => 'Daftar layanan maksimal :max baris.',
            'detail_layanan.*.id_layanan.exists' => 'Layanan yang dipilih tidak ditemukan atau sudah tidak aktif.',
            'detail_layanan.*.jumlah.max' => 'Setiap layanan hanya dapat dipesan satu kali per mobil.',
        ];
    }
}
