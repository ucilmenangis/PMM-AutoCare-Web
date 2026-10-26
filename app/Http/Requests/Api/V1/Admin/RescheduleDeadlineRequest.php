<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Services\DeadlineService;
use App\Support\ValidasiNama;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Reschedule deadline servis (PRD fitur deadline § 7.4).
 *
 * `expected_deadline_version` wajib dikirim agar request yang basi tidak
 * menimpa perubahan yang lebih baru — menghindari lost update.
 */
class RescheduleDeadlineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Alasan dirapikan dulu agar spasi ganda tidak menghitung panjang teks. */
    protected function prepareForValidation(): void
    {
        $this->merge(['alasan' => ValidasiNama::rapikan($this->input('alasan'))]);
    }

    public function rules(): array
    {
        return [
            'target_selesai_at' => ['required', 'date'],
            'red_threshold_minutes' => [
                'nullable', 'integer', 'min:0',
                'max:'.DeadlineService::THRESHOLD_MAKS,
            ],
            // Simbol seperti < > # $ % @ ditolak, sama dengan panel web.
            'alasan' => [
                'required', 'string', 'min:10', 'max:1000',
                'regex:'.ValidasiNama::POLA,
            ],
            'expected_deadline_version' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'target_selesai_at.required' => 'Kolom target selesai wajib diisi.',
            'alasan.required' => 'Alasan reschedule wajib diisi agar dapat diaudit.',
            'alasan.min' => 'Alasan reschedule minimal :min karakter agar jelas bagi pelanggan.',
            'alasan.regex' => 'Alasan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
            'expected_deadline_version.required' => 'Kolom versi deadline wajib dikirim untuk mencegah perubahan tertimpa.',
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $value = $this->input('target_selesai_at');

            if (is_string($value) && $value !== ''
                && ! preg_match('/(?:Z|[+-]\d{2}:\d{2})$/D', trim($value))) {
                $validator->errors()->add(
                    'target_selesai_at',
                    'Datetime API wajib menyertakan offset timezone atau akhiran Z.',
                );
            }
        });
    }
}
