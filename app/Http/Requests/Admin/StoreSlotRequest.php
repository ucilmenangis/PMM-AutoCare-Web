<?php

namespace App\Http\Requests\Admin;

use App\Models\SlotJadwal;
use App\Support\WaktuBisnis;
use Illuminate\Foundation\Http\FormRequest;

class StoreSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Tanggal lampau ditolak: slot yang sudah lewat tidak boleh
            // dibuat, karena tidak akan pernah lolos gate booking.
            'tanggal' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.SlotJadwal::sekarang()->toDateString()],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'kuota' => ['required', 'integer', 'min:1', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'tanggal.required' => 'Tanggal slot wajib diisi.',
            'tanggal.date_format' => 'Format tanggal tidak valid.',
            'tanggal.after_or_equal' => 'Tanggal slot tidak boleh di masa lampau. Pilih hari ini atau setelahnya.',
            'jam_mulai.required' => 'Jam mulai wajib diisi.',
            'jam_mulai.date_format' => 'Format jam mulai tidak valid (contoh: 08:00).',
            'jam_selesai.required' => 'Jam selesai wajib diisi.',
            'jam_selesai.after' => 'Jam selesai harus lebih besar dari jam mulai.',
            'kuota.required' => 'Kuota wajib diisi.',
            'kuota.min' => 'Kuota minimal 1.',
            'kuota.max' => 'Kuota maksimal 20.',
        ];
    }

    /**
     * Satu jam hanya boleh punya satu slot (ada unique index pada
     * tanggal + jam_mulai).
     *
     * Kolom jam_mulai bertipe TIME sehingga tersimpan sebagai "08:00:00",
     * sedangkan form mengirim "08:00". Keduanya perlu disamakan lebih dulu,
     * kalau tidak pemeriksaan ini meleset dan pelanggaran unique index
     * muncul sebagai error 500.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function ($validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $mulai = WaktuBisnis::gabung($this->input('tanggal'), $this->input('jam_mulai'));

                if (! $mulai->isAfter(WaktuBisnis::sekarang())) {
                    $validator->errors()->add(
                        'jam_mulai',
                        'Waktu mulai slot harus lebih besar dari waktu bisnis sekarang.',
                    );

                    return;
                }

                $bentrok = SlotJadwal::whereDate('tanggal', $this->input('tanggal'))
                    ->get(['jam_mulai'])
                    ->contains(fn (SlotJadwal $slot) => substr($slot->jam_mulai, 0, 5) === $this->input('jam_mulai'));

                if ($bentrok) {
                    $validator->errors()->add(
                        'jam_mulai',
                        'Slot pada tanggal dan jam tersebut sudah ada. Silakan pilih jam lain.',
                    );
                }
            },
        ];
    }
}
