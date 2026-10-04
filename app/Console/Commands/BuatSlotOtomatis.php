<?php

namespace App\Console\Commands;

use App\Models\SlotJadwal;
use App\Support\WaktuBisnis;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * SATU-SATUNYA jalan lahir slot jadwal.
 *
 * Jam tiap slot dibentuk otomatis: rentang jam operasional
 * (config app.jam_buka s.d. app.jam_tutup) dibagi menjadi
 * `app.template_slot_harian` slot, masing-masing berdurasi
 * `app.template_slot_durasi` menit, berurutan mulai jam buka.
 * Slot terakhir dipangkas tepat di jam tutup.
 *
 * Contoh bawaan (08:30–17:30, 5 slot × 120 menit):
 *   08:30–10:30, 10:30–12:30, 12:30–14:30, 14:30–16:30, 16:30–17:30
 *
 * Dijadwalkan jalan tiap 00:00 waktu bisnis (lihat routes/console.php).
 * Yang digenerate HANYA hari yang sedang berjalan: tiap pergantian hari
 * slot hari baru dibuka dengan kuota penuh, jadi admin tidak pernah
 * membuat slot manual dan tidak ada jadwal yang menumpuk ke depan.
 *
 * Idempoten: slot yang bentrok dengan slot yang sudah ada dilewati, jadi
 * aman dijalankan berulang (mis. saat hari ini slotnya belum dibuat).
 * Slot yang sudah diedit admin tidak pernah ditimpa.
 */
class BuatSlotOtomatis extends Command
{
    protected $signature = 'slot:buat-otomatis {--hari=1 : Jumlah hari yang digenerate, bawaan hari ini saja}';

    protected $description = 'Buat slot jadwal otomatis dari jumlah dan durasi template';

    /**
     * Bangun pasangan jam template (H:i:s) dari jumlah slot + durasi.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public function handle(): int
    {
        $jumlahHari = max(1, (int) $this->option('hari'));
        $kapasitas = SlotJadwal::jumlahMekanikAktif();
        $template = $this->bungkusan();
        $dibuat = 0;

        foreach (range(0, $jumlahHari - 1) as $offset) {
            $tanggal = WaktuBisnis::hariIni()->addDays($offset)->toDateString();
            $slotAda = SlotJadwal::whereDate('tanggal', $tanggal)->get(['jam_mulai', 'jam_selesai']);

            foreach ($template as [$mulai, $selesai]) {
                $mulai = $this->normalkan($mulai);
                $selesai = $this->normalkan($selesai);

                // Jadwal hari itu selalu dibuat penuh walau jamnya sudah
                // lewat. Slot lewat tetap tertutup bagi pelanggan lewat
                // gate (SlotJadwal::scopeTersedia), jadi tidak ada booking
                // yang lolos, tapi tabel admin tidak pernah kosong.
                $bentrok = $slotAda->contains(
                    fn (SlotJadwal $slot) => $this->normalkan($slot->jam_mulai) < $selesai
                        && $mulai < $this->normalkan($slot->jam_selesai)
                );

                if ($bentrok) {
                    continue;
                }

                $slotAda->push(SlotJadwal::create([
                    'tanggal' => $tanggal,
                    'jam_mulai' => $mulai,
                    'jam_selesai' => $selesai,
                    'kapasitas' => $kapasitas,
                    'terisi' => 0,
                    'status' => SlotJadwal::STATUS_DIBUKA,
                ]));
                $dibuat++;
            }
        }

        $this->info("Slot otomatis dibuat: {$dibuat} (kuota {$kapasitas} per slot, {$jumlahHari} hari digenerate).");

        return self::SUCCESS;
    }

    private function normalkan(string $jam): string
    {
        return strlen($jam) === 5 ? $jam.':00' : substr($jam, 0, 8);
    }

    /**
     * Bagi jam operasional menjadi slot berurutan tanpa jeda.
     *
     * Mulai dari jam_buka, berturut-turut sepanjang template_slot_durasi,
     * sebanyak template_slot_harian slot. Slot yang melewati jam_tutup
     * dipangkas sampai jam_tutup; kalau tidak tersisa waktu sama sekali,
     * pembagian berhenti.
     */
    private function bungkusan(): array
    {
        $buka = Carbon::parse(config('app.jam_buka'));
        $tutup = Carbon::parse(config('app.jam_tutup'));
        $durasi = max(1, (int) config('app.template_slot_durasi', 120));
        $jumlah = max(1, (int) config('app.template_slot_harian', 5));

        $template = [];

        for ($i = 0; $i < $jumlah; $i++) {
            $mulai = $buka->copy()->addMinutes($i * $durasi);
            $selesai = $mulai->copy()->addMinutes($durasi)->min($tutup);

            if ($mulai->gte($selesai)) {
                break;
            }

            $template[] = [$mulai->format('H:i:s'), $selesai->format('H:i:s')];
        }

        return $template;
    }
}
