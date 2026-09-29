<?php

namespace App\Http\Requests\Admin;

use App\Models\Mekanik;
use App\Models\SlotJadwal;
use App\Support\WaktuBisnis;
use Illuminate\Foundation\Http\FormRequest;

class StoreSlotRequest extends FormRequest
{
    /** Jam buka bengkel — batas bawah slot. */
    private const string BUKA = '07:00:00';

    /** Jam tutup bengkel — batas atas slot. */
    private const string TUTUP = '21:00:00';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Kuota maksimal diikat ke jumlah mekanik aktif (temuan BA #6):
     * kuota slot tidak boleh melampaui tenaga yang tersedia.
     */
    private static function kuotaMaksimal(): int
    {
        return max(1, Mekanik::where('aktif', true)->count());
    }

    /**
     * Samakan panjang jam ke H:i:s agar perbandingan string setara dengan
     * perbandingan waktu. Input dari `<input type="time">` berformat H:i,
     * sedangkan konstanta memakai H:i:s.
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
            // Tanggal lampau ditolak: slot yang sudah lewat tidak boleh
            // dibuat, karena tidak akan pernah lolos gate booking.
            'tanggal' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.SlotJadwal::sekarang()->toDateString()],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'kuota' => ['required', 'integer', 'min:1', 'max:'.self::kuotaMaksimal()],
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
            'kuota.max' => 'Kuota maksimal :max — sesuaikan dengan jumlah mekanik aktif.',
        ];
    }

    /**
     * Aturan lintas-field yang tidak bisa dinyatakan sebagai aturan biasa.
     *
     * Empat penjagaan:
     * 1. Waktu mulai harus setelah waktu bisnis sekarang.
     * 2. Jam mulai & selesai dalam jam operasional bengkel (07:00–21:00).
     * 3. Slot tidak boleh tumpang tindih dengan slot lain di tanggal sama.
     * 4. Kuota maksimal = jumlah mekanik aktif (bukan angka tetap).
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

                $tanggal = $this->input('tanggal');
                $jamMulai = $this->normalkanJam($this->input('jam_mulai'));
                $jamSelesai = $this->normalkanJam($this->input('jam_selesai'));

                // ── 1. Jam operasional ─────────────────────────────────
                // Kedua sisi dinormalkan ke H:i:s lebih dulu: perbandingan
                // string TIDAK setara dengan perbandingan waktu. "07:00" <
                // "07:00:00" bernilai BENAR secara leksikografis, sehingga jam
                // yang tepat berada di batas buka ikut ditolak.
                if ($jamMulai < self::BUKA || $jamSelesai > self::TUTUP) {
                    $validator->errors()->add(
                        'jam_mulai',
                        'Jam operasional bengkel: '.substr(self::BUKA, 0, 5)
                            .'–'.substr(self::TUTUP, 0, 5).'.',
                    );

                    return;
                }

                // ── 2. Waktu mulai setelah sekarang ───────────────────
                $mulai = WaktuBisnis::gabung($tanggal, $jamMulai);
                if (! $mulai->isAfter(WaktuBisnis::sekarang())) {
                    $validator->errors()->add(
                        'jam_mulai',
                        'Waktu mulai slot harus lebih besar dari waktu bisnis sekarang.',
                    );

                    return;
                }

                // ── 3. Tumpang tindih ─────────────────────────────────
                // Pengecekan lama hanya membandingkan jam_mulai persis.
                // Slot 08:00–10:00 dan 09:00–11:00 sama-sama lolos karena
                // jam_mulai berbeda, padahal rentang 09:00–10:00 bentrok.
                $bentrok = SlotJadwal::whereDate('tanggal', $tanggal)
                    ->get(['jam_mulai', 'jam_selesai'])
                    ->contains(function (SlotJadwal $slot) use ($jamMulai, $jamSelesai) {
                        // Tumpang tindih bila: baru.mulai < lama.selesai
                        //                    DAN lama.mulai < baru.selesai.
                        return $jamMulai < substr($slot->jam_selesai, 0, 5)
                            && substr($slot->jam_mulai, 0, 5) < $jamSelesai;
                    });

                if ($bentrok) {
                    $validator->errors()->add(
                        'jam_mulai',
                        'Jam slot tumpang tindih dengan slot lain di tanggal ini. '
                            .'Pilih rentang yang tidak saling menimpa.',
                    );
                }
            },
        ];
    }
}
