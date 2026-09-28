<?php

namespace App\Http\Requests\Admin;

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
     * id_layanan; baris seperti itu dibuang sebelum validasi.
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
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'id_pelanggan' => ['required', 'integer', Rule::exists('tb_pelanggan', 'id_pelanggan')],
            ...$this->aturanRincian(),
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function aturanRincian(): array
    {
        return [
            'id_mobil' => ['required', 'integer', Rule::exists('tb_mobil', 'id_mobil')],
            'id_slot' => ['nullable', 'integer', Rule::exists('tb_slot_jadwal', 'id_slot')],
            'keluhan' => ['required', 'string', 'max:2000'],
            'detail_layanan' => ['required', 'array', 'min:1'],
            'detail_layanan.*.id_layanan' => [
                'required', 'integer', 'distinct',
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
            'keluhan.max' => 'Keluhan maksimal :max karakter.',
            'detail_layanan.required' => 'Pilih minimal satu layanan servis.',
            'detail_layanan.min' => 'Pilih minimal satu layanan servis.',
            'detail_layanan.*.id_layanan.distinct' => 'Layanan yang sama tidak boleh dipilih dua kali.',
            'detail_layanan.*.id_layanan.exists' => 'Layanan yang dipilih tidak ditemukan atau sudah tidak aktif.',
            'detail_layanan.*.jumlah.min' => 'Jumlah layanan minimal 1.',
            'detail_layanan.*.jumlah.max' => 'Setiap layanan hanya dapat dipesan satu kali per mobil.',
        ];
    }
}
