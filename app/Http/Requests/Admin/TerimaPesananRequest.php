<?php

namespace App\Http\Requests\Admin;

use App\Services\DeadlineService;
use App\Support\WaktuBisnis;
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
            // Nilai awalnya disarankan dari total estimasi layanan, tetapi
            // admin tetap bebas mengubah atau mengosongkannya (keputusan PO no.9).
            'target_selesai_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'red_threshold_minutes' => [
                'nullable', 'integer', 'min:0',
                'max:'.DeadlineService::THRESHOLD_MAKS,
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'id_mekanik.required' => 'Harap pilih mekanik bertugas terlebih dahulu.',
            'id_mekanik.exists' => 'Mekanik yang dipilih tidak ditemukan atau sudah tidak aktif.',
            'target_selesai_at.after' => 'Target selesai harus berada di waktu yang akan datang.',
            'red_threshold_minutes.max' => 'Ambang merah maksimal :max menit.',
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $value = $this->input('target_selesai_at');

            if (! is_string($value) || $value === ''
                || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $value)) {
                return;
            }

            if (! WaktuBisnis::parseWebDateTime($value)->isAfter(now())) {
                $validator->errors()->add(
                    'target_selesai_at',
                    'Target selesai harus berada di waktu yang akan datang.',
                );
            }
        });
    }
}
