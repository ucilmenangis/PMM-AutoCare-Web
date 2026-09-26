<?php

namespace App\Http\Requests\Admin;

use App\Services\DeadlineService;
use App\Support\WaktuBisnis;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Form jadwal ulang deadline dari panel admin web (PRD § 7.4).
 *
 * `alasan` wajib — pelanggan melihatnya sebagai konteks penundaan.
 * `expected_deadline_version` wajib — form memuat versi saat halaman
 * dirender; bila versi berubah sebelum submit (admin lain lebih dulu),
 * server menolak dan admin dimuat ulang alih-alih menimpa tanpa sadar.
 */
class RescheduleDeadlineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'target_selesai_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'red_threshold_minutes' => [
                'nullable', 'integer', 'min:0',
                'max:'.DeadlineService::THRESHOLD_MAKS,
            ],
            'alasan' => ['required', 'string', 'max:500'],
            'expected_deadline_version' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'target_selesai_at.date_format' => 'Target selesai harus berformat YYYY-MM-DDTHH:MM.',
            'target_selesai_at.required' => 'Target selesai baru wajib diisi.',
            'red_threshold_minutes.max' => 'Ambang merah maksimal :max menit.',
            'alasan.required' => 'Alasan penjadwalan ulang wajib diisi agar pelanggan memahami konteksnya.',
            'alasan.max' => 'Alasan maksimal :max karakter.',
            'expected_deadline_version.required' => 'Versi deadline tidak terbaca — muat ulang halaman.',
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $value = $this->input('target_selesai_at');

            if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $value)) {
                return;
            }

            if (! WaktuBisnis::parseWebDateTime($value)->isAfter(now())) {
                $validator->errors()->add(
                    'target_selesai_at',
                    'Target selesai baru harus berada di waktu yang akan datang.',
                );
            }
        });
    }
}
