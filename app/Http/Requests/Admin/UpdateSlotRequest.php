<?php

namespace App\Http\Requests\Admin;

use App\Models\SlotJadwal;
use App\Support\WaktuBisnis;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'kuota' => ['required', 'integer', 'min:1', 'max:20'],
            'status' => ['required', Rule::in([
                SlotJadwal::STATUS_DIBUKA,
                SlotJadwal::STATUS_DITUTUP,
            ])],
        ];
    }

    public function messages(): array
    {
        return [
            'jam_mulai.required' => 'Jam mulai wajib diisi.',
            'jam_mulai.date_format' => 'Format jam mulai tidak valid (contoh: 08:00).',
            'jam_selesai.required' => 'Jam selesai wajib diisi.',
            'jam_selesai.after' => 'Jam selesai harus lebih besar dari jam mulai.',
            'kuota.required' => 'Kuota wajib diisi.',
            'kuota.min' => 'Kuota minimal 1.',
            'kuota.max' => 'Kuota maksimal 20.',
            'kuota.gte' => 'Kuota tidak boleh lebih kecil dari jumlah mobil yang sudah terisi.',
            'status.required' => 'Status slot wajib dipilih.',
            'status.in' => 'Status slot tidak valid.',
        ];
    }

    /**
     * Aturan lintas-field yang tidak bisa dinyatakan sebagai aturan biasa.
     *
     * Empat penjagaan:
     * 1. Slot yang sudah lewat tidak boleh diubah jadwalnya — itu "membalik"
     *    jadwal booking yang sudah terjadi dan tidak punya makna bisnis.
     * 2. Slot future tidak boleh dipindah ke waktu yang sudah lewat.
     * 3. Kuota tidak boleh turun di bawah `terisi` (PRD § 9 no.3).
     * 4. Jam tidak boleh bentrok dengan slot lain di tanggal yang sama.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function ($validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $slot = $this->route('slot');
                if ($slot instanceof SlotJadwal && $slot->waktuMulai()->lessThanOrEqualTo(WaktuBisnis::sekarang())) {
                    $validator->errors()->add(
                        'jam_mulai',
                        "Slot ini sudah lewat ({$slot->tanggal->format('d/m/Y')} "
                            .substr($slot->jam_mulai, 0, 5).') dan jadwalnya tidak dapat diubah lagi.',
                    );

                    return;
                }

                if ($slot instanceof SlotJadwal) {
                    $mulai = WaktuBisnis::gabung($slot->tanggal, $this->input('jam_mulai'));

                    if (! $mulai->isAfter(WaktuBisnis::sekarang())) {
                        $validator->errors()->add(
                            'jam_mulai',
                            'Waktu mulai slot harus lebih besar dari waktu bisnis sekarang.',
                        );

                        return;
                    }
                }

                if ($slot instanceof SlotJadwal && (int) $this->input('kuota') < (int) $slot->terisi) {
                    $validator->errors()->add(
                        'kuota',
                        "Kuota tidak boleh lebih kecil dari jumlah yang sudah terisi ({$slot->terisi} mobil).",
                    );

                    return;
                }

                $this->periksaBentrok($validator);
            },
        ];
    }

    /**
     * Cegah jadwal bentrok dengan slot lain pada tanggal yang sama.
     *
     * Tabel memakai unique index (tanggal, jam_mulai), jadi tanpa
     * pemeriksaan ini pelanggaran database muncul sebagai error 500.
     */
    private function periksaBentrok($validator): void
    {
        $slot = $this->route('slot');

        if ($slot === null) {
            return;
        }

        // Kecualikan slot yang sedang diedit, agar menyimpan tanpa
        // mengubah jam tidak dianggap bentrok dengan dirinya sendiri.
        $bentrok = SlotJadwal::whereDate('tanggal', $slot->tanggal)
            ->where('id_slot', '!=', $slot->id_slot)
            ->get(['jam_mulai'])
            ->contains(fn (SlotJadwal $lain) => substr($lain->jam_mulai, 0, 5) === $this->input('jam_mulai'));

        if ($bentrok) {
            $validator->errors()->add(
                'jam_mulai',
                'Sudah ada slot lain pada tanggal dan jam tersebut. Silakan pilih jam lain.',
            );
        }
    }
}
