<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Services\DeadlineService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Penetapan deadline servis (PRD fitur deadline § 7.3).
 *
 * `target_selesai_at` wajib berupa datetime eksplisit dengan offset atau UTC
 * sehingga server tidak boleh menebak dari jam perangkat mobile.
 */
class StoreDeadlineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'target_selesai_at' => ['required', 'date'],
            'red_threshold_minutes' => [
                'nullable', 'integer', 'min:0',
                'max:'.DeadlineService::THRESHOLD_MAKS,
            ],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'target_selesai_at.required' => 'Kolom target selesai wajib diisi.',
            'target_selesai_at.date' => 'Kolom target selesai harus berupa tanggal yang valid.',
            'red_threshold_minutes.integer' => 'Kolom ambang merah harus berupa bilangan bulat.',
            'red_threshold_minutes.min' => 'Kolom ambang merah tidak boleh negatif.',
            'red_threshold_minutes.max' => 'Kolom ambang merah maksimal :max menit.',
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
