<?php

namespace App\Http\Requests\Admin;

use App\Models\Mekanik;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Support\WaktuBisnis;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Kuota maksimal diikat ke jumlah mekanik aktif (temuan BA #6).
     */
    private static function kuotaMaksimal(): int
    {
        return max(1, Mekanik::where('aktif', true)->count());
    }

    /**
     * Samakan panjang jam ke H:i:s agar perbandingan string setara dengan
     * perbandingan waktu. Input `<input type="time">` berformat H:i,
     * sedangkan konstanta memakai H:i:s — dan "07:00" < "07:00:00" bernilai
     * BENAR secara leksikografis, sehingga batas buka ikut ditolak.
     */
    private function normalkanJam(?string $jam): string
    {
        return match (substr_count((string) $jam, ':')) {
            1 => $jam.':00',
            2 => (string) $jam,
            default => (string) $jam,
        };
    }

    public function rules(): array
    {
        return [
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'kuota' => ['required', 'integer', 'min:1', 'max:'.self::kuotaMaksimal()],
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
            'kuota.max' => 'Kuota maksimal :max — sesuaikan dengan jumlah mekanik aktif.',
            'kuota.gte' => 'Kuota tidak boleh lebih kecil dari jumlah mobil yang sudah terisi.',
            'status.required' => 'Status slot wajib dipilih.',
            'status.in' => 'Status slot tidak valid.',
        ];
    }

    /**
     * Aturan lintas-field yang tidak bisa dinyatakan sebagai aturan biasa.
     *
     * Lima penjagaan:
     * 1. Slot yang sudah lewat tidak boleh diubah jadwalnya.
     * 2. Slot future tidak boleh dipindah ke waktu yang sudah lewat.
     * 3. Jam harus dalam jam operasional bengkel (lihat config app.jam_buka dan app.jam_tutup).
     * 4. Kuota tidak boleh turun di bawah `terisi` (PRD § 9 no.3).
     * 5. Jam tidak boleh tumpang tindih dengan slot lain di tanggal sama.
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

                // ── Jam operasional (temuan BA #9) ─────────────────────
                // Dinormalkan ke H:i:s lebih dulu — lihat normalkanJam().
                $jamMulai = $this->normalkanJam($this->input('jam_mulai'));
                $jamSelesai = $this->normalkanJam($this->input('jam_selesai'));

                // Jam slot yang sudah dipesan tidak boleh dipindah, karena
                // pelanggan sudah berencana datang di jam semula (temuan BA #3).
                // Kuota dan status buka/tutup tetap boleh diubah.
                if ($slot instanceof SlotJadwal
                    && ($jamMulai !== $this->normalkanJam($slot->jam_mulai) || $jamSelesai !== $this->normalkanJam($slot->jam_selesai))
                    && $slot->pesanan()->whereIn('status', Pesanan::STATUS_AKTIF)->exists()) {
                    $validator->errors()->add(
                        'jam_mulai',
                        'Jam slot ini tidak dapat diubah karena sudah ada pesanan aktif. '
                            .'Ubah kuota atau tutup slot, lalu buat slot baru bila perlu jam lain.',
                    );

                    return;
                }

                if ($jamMulai < config('app.jam_buka') || $jamSelesai > config('app.jam_tutup')) {
                    $validator->errors()->add(
                        'jam_mulai',
                        'Jam operasional bengkel: '.substr(config('app.jam_buka'), 0, 5).' s.d. '.substr(config('app.jam_tutup'), 0, 5).'.',
                    );

                    return;
                }

                // ── Waktu mulai setelah sekarang ──────────────────────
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

                $this->periksaTumpangTindih($validator);
            },
        ];
    }

    /**
     * Cegah dua slot di tanggal sama saling menimpa rentang waktunya.
     *
     * Pengecekan lama hanya membandingkan `jam_mulai` persis — slot
     * 08:00–10:00 dan 09:00–11:00 sama-sama lolos padahal rentang
     * 09:00–10:00 bentrok (temuan BA #9).
     *
     * @param  Validator  $validator
     */
    private function periksaTumpangTindih($validator): void
    {
        $slot = $this->route('slot');

        if ($slot === null) {
            return;
        }

        $jamMulai = $this->input('jam_mulai');
        $jamSelesai = $this->input('jam_selesai');

        // Kecualikan slot yang sedang diedit, agar menyimpan tanpa
        // mengubah jam tidak dianggap bentrok dengan dirinya sendiri.
        $bentrok = SlotJadwal::whereDate('tanggal', $slot->tanggal)
            ->where('id_slot', '!=', $slot->id_slot)
            ->get(['jam_mulai', 'jam_selesai'])
            ->contains(function (SlotJadwal $lain) use ($jamMulai, $jamSelesai) {
                // Tumpang tindih bila: baru.mulai < lama.selesai
                //                    DAN lama.mulai < baru.selesai.
                return $jamMulai < substr($lain->jam_selesai, 0, 5)
                    && substr($lain->jam_mulai, 0, 5) < $jamSelesai;
            });

        if ($bentrok) {
            $validator->errors()->add(
                'jam_mulai',
                'Jam slot tumpang tindih dengan slot lain di tanggal ini. '
                    .'Pilih rentang yang tidak saling menimpa.',
            );
        }
    }
}
