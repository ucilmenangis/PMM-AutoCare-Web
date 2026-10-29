<?php

namespace App\Http\Requests\Admin;

use App\Models\Mekanik;
use App\Models\Pesanan;
use App\Services\DeadlineService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TerimaPesananRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_mekanik' => [
                'required', 'integer',
                Rule::exists('tb_mekanik', 'id_mekanik')->where('aktif', true),
            ],
            // Deadline bersifat OPSIONAL: admin boleh menerima pesanan tanpa
            // menetapkannya, dan pesanan itu mengembalikan `deadline: null`.
            // Yang dikirim form adalah DURASI dalam menit (bukan tanggal):
            // bengkel tidak menetapkan selesai di tanggal lain, jadi target
            // dihitung server dari waktu bisnis sekarang + durasi ini.
            // Plafon THRESHOLD_MAKS adalah pengaman bila pesanan belum punya
            // layanan sehingga tidak ada saran estimasi (keputusan PO no.9).
            'durasi_target_menit' => [
                'nullable', 'integer', 'min:1',
                'max:'.DeadlineService::THRESHOLD_MAKS,
            ],
            'red_threshold_minutes' => [
                'nullable', 'integer', 'min:1',
                'max:'.DeadlineService::THRESHOLD_MAKS,
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'id_mekanik.required' => 'Harap pilih mekanik bertugas terlebih dahulu.',
            'id_mekanik.exists' => 'Mekanik yang dipilih tidak ditemukan atau sudah tidak aktif.',
            'durasi_target_menit.integer' => 'Perkiraan selesai harus berupa angka menit.',
            'durasi_target_menit.min' => 'Perkiraan selesai minimal 1 menit.',
            'durasi_target_menit.max' => 'Perkiraan selesai maksimal :max menit.',
            'red_threshold_minutes.integer' => 'Ambang merah harus berupa angka menit.',
            'red_threshold_minutes.min' => 'Ambang merah minimal 1 menit.',
            'red_threshold_minutes.max' => 'Ambang merah maksimal :max menit.',
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->tolakMekanikBentrokSlot($validator);

            $durasi = $this->input('durasi_target_menit');
            $ambang = $this->input('red_threshold_minutes');

            if (! is_numeric($durasi) || (int) $durasi < 1) {
                return;
            }

            $durasi = (int) $durasi;

            // Saran dari total estimasi layanan menjadi PLAFON, bukan sekadar
            // nilai awal — admin tidak boleh menetapkan selesai lebih lama
            // dari perkiraan pengerjaan seluruh layanannya.
            $saran = $this->saranEstimasiMenit();

            if ($saran > 0 && $durasi > $saran) {
                $validator->errors()->add(
                    'durasi_target_menit',
                    "Perkiraan selesai maksimal {$saran} menit sesuai estimasi layanan.",
                );
            }

            // Sanitasi penting: ambang merah adalah sisa waktu kapan peringatan
            // menyala. Bila ambang lebih besar dari perkiraan selesai, warning
            // sudah menyala begitu pesanan diterima — nilai itu tidak bermakna.
            if (is_numeric($ambang) && (int) $ambang > $durasi) {
                $validator->errors()->add(
                    'red_threshold_minutes',
                    "Ambang merah maksimal {$durasi} menit, tidak boleh melebihi perkiraan selesai.",
                );
            }
        });
    }

    /** Satu mekanik tidak boleh memegang dua mobil di slot yang sama. */
    private function tolakMekanikBentrokSlot(Validator $validator): void
    {
        $pesanan = $this->route('pesanan');

        if (! $pesanan instanceof Pesanan || $pesanan->id_slot === null || $validator->errors()->has('id_mekanik')) {
            return;
        }

        $mekanik = Mekanik::find($this->input('id_mekanik'));

        if ($mekanik?->bertugasDiSlot($pesanan->id_slot)) {
            $validator->errors()->add(
                'id_mekanik',
                "Mekanik {$mekanik->nama} sudah memegang pesanan lain di jadwal yang sama. Pilih mekanik lain.",
            );
        }
    }

    /**
     * Saran perkiraan selesai dari total estimasi layanan pesanan.
     */
    private function saranEstimasiMenit(): int
    {
        $pesanan = $this->route('pesanan');

        return $pesanan instanceof Pesanan ? $pesanan->totalEstimasiMenit() : 0;
    }
}
