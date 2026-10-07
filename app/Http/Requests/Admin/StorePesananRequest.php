<?php

namespace App\Http\Requests\Admin;

use App\Support\ValidasiNama;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Pesanan yang dibuat admin atas nama pelanggan terdaftar.
 *
 * Gate slot dan kepemilikan mobil sengaja tidak diperiksa di sini: keduanya
 * wajib diperiksa ulang di dalam transaksi berkunci (BookingService), jadi
 * pemeriksaan di request hanya akan menjadi salinan yang bisa basi.
 */
class StorePesananRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Baris layanan yang tidak dicentang tetap mengirim jumlah tanpa
     * id_layanan; baris seperti itu dibuang sebelum validasi. Keluhan
     * dirapikan agar spasi ganda tidak menghitung panjang teks.
     */
    protected function prepareForValidation(): void
    {
        $detail = $this->input('detail_layanan');

        if (is_array($detail)) {
            $this->merge([
                'detail_layanan' => array_values(array_filter(
                    $detail,
                    fn ($baris) => is_array($baris) && filled($baris['id_layanan'] ?? null),
                )),
            ]);
        }

        if ($this->input('id_slot') === '') {
            $this->merge(['id_slot' => null]);
        }

        $this->merge(['keluhan' => ValidasiNama::rapikan($this->input('keluhan'))]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'id_pelanggan' => ['required', 'integer', 'min:1', Rule::exists('tb_pelanggan', 'id_pelanggan')],
            ...$this->aturanRincian(),
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function aturanRincian(): array
    {
        return [
            'id_mobil' => ['required', 'integer', 'min:1', Rule::exists('tb_mobil', 'id_mobil')],
            'id_slot' => ['nullable', 'integer', 'min:1', Rule::exists('tb_slot_jadwal', 'id_slot')],
            // Keluhan hanya boleh huruf, angka, spasi, dan tanda baca wajar —
            // simbol seperti < > # $ % @ ditolak agar data tetap bersih.
            'keluhan' => [
                'required', 'string', 'min:10', 'max:2000',
                'regex:'.ValidasiNama::POLA,
            ],
            // 20 baris plafon wajar daftar layanan; melebihi itu hampir pasti
            // salah kirim data, dan tiap baris memicu query exists.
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
            'id_pelanggan.required' => 'Pilih pelanggan terlebih dahulu.',
            'id_pelanggan.exists' => 'Pelanggan yang dipilih tidak ditemukan.',
            'id_mobil.required' => 'Pilih mobil pelanggan terlebih dahulu.',
            'id_mobil.exists' => 'Mobil yang dipilih tidak ditemukan.',
            'id_slot.exists' => 'Slot jadwal yang dipilih tidak ditemukan.',
            'keluhan.required' => 'Keluhan kendaraan wajib diisi.',
            'keluhan.min' => 'Keluhan minimal :min karakter.',
            'keluhan.max' => 'Keluhan maksimal :max karakter.',
            'keluhan.regex' => 'Keluhan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
            'detail_layanan.max' => 'Daftar layanan maksimal :max baris.',
            'detail_layanan.*.id_layanan.distinct' => 'Layanan yang sama tidak boleh dipilih dua kali.',
            'detail_layanan.*.id_layanan.exists' => 'Layanan yang dipilih tidak ditemukan atau sudah tidak aktif.',
            'detail_layanan.*.jumlah.min' => 'Jumlah layanan minimal 1.',
            'detail_layanan.*.jumlah.max' => 'Setiap layanan hanya dapat dipesan satu kali per mobil.',
        ];
    }
}
