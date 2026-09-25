<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Services\DeadlineService;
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

    public function rules(): array
    {
        return [
            'target_selesai_at' => ['required', 'date'],
            'red_threshold_minutes' => [
                'nullable', 'integer', 'min:0',
                'max:'.DeadlineService::THRESHOLD_MAKS,
            ],
            'alasan' => ['required', 'string', 'min:10', 'max:1000'],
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
            'expected_deadline_version.required' => 'Kolom versi deadline wajib dikirim untuk mencegah perubahan tertimpa.',
        ];
    }
}
