<?php

namespace App\Console\Commands;

use App\Models\SlotJadwal;
use App\Support\WaktuBisnis;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Satu-satunya jalan lahir slot jadwal; jam dibagi dari config jam buka-tutup,
 * idempoten (slot bentrok dilewati), dan hanya hari berjalan yang digenerate.
 */
class BuatSlotOtomatis extends Command
{
    protected $signature = 'slot:buat-otomatis {--hari=1 : Jumlah hari yang digenerate, bawaan hari ini saja}';

    protected $description = 'Buat slot jadwal otomatis dari jumlah dan durasi template';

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

                // Jadwal tetap dibuat penuh walau jamnya sudah lewat; slot lewat
                // tertutup oleh gate SlotJadwal::scopeTersedia, jadi tidak ada booking yang lolos.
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
     * Bagi jam operasional menjadi slot berurutan tanpa jeda; slot yang melewati
     * jam tutup dipangkas, dan pembagian berhenti bila tidak ada sisa waktu.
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
