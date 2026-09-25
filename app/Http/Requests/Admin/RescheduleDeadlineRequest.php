<?php

namespace App\Http\Requests\Admin;

use App\Services\DeadlineService;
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
            'target_selesai_at' => ['required', 'date', 'after:now'],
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
            'target_selesai_at.required' => 'Target selesai baru wajib diisi.',
            'target_selesai_at.after' => 'Target selesai baru harus berada di waktu yang akan datang.',
            'red_threshold_minutes.max' => 'Ambang merah maksimal :max menit.',
            'alasan.required' => 'Alasan penjadwalan ulang wajib diisi agar pelanggan memahami konteksnya.',
            'alasan.max' => 'Alasan maksimal :max karakter.',
            'expected_deadline_version.required' => 'Versi deadline tidak terbaca — muat ulang halaman.',
        ];
    }
}
