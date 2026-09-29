<?php

namespace App\Console\Commands;

use App\Models\SlotJadwal;
use App\Support\WaktuBisnis;
use Illuminate\Console\Command;

/**
 * Buat slot jadwal untuk beberapa hari ke depan dari template di
 * config app.template_slot, agar admin tidak perlu membuat slot manual
 * setiap hari.
 *
 * Idempoten: slot yang bentrok dengan slot yang sudah ada (buatan admin
 * maupun putaran sebelumnya) dilewati, jadi aman dijalankan berulang.
 * Slot yang sudah ditutup atau diedit admin tidak pernah ditimpa.
 */
class BuatSlotOtomatis extends Command
{
    protected $signature = 'slot:buat-otomatis {--hari= : Jumlah hari ke depan, bawaan dari config}';

    protected $description = 'Buat slot jadwal otomatis dari template jam operasional';

    public function handle(): int
    {
        $jumlahHari = max(1, (int) ($this->option('hari') ?: config('app.jadwal_otomatis_hari')));
        $kapasitas = SlotJadwal::jumlahMekanikAktif();
        $sekarang = WaktuBisnis::sekarang();
        $dibuat = 0;

        foreach (range(0, $jumlahHari - 1) as $offset) {
            $tanggal = WaktuBisnis::hariIni()->addDays($offset)->toDateString();
            $slotAda = SlotJadwal::whereDate('tanggal', $tanggal)->get(['jam_mulai', 'jam_selesai']);

            foreach (config('app.template_slot') as [$mulai, $selesai]) {
                $mulai = $this->normalkan($mulai);
                $selesai = $this->normalkan($selesai);

                if (! WaktuBisnis::gabung($tanggal, $mulai)->isAfter($sekarang)) {
                    continue;
                }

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

        $this->info("Slot otomatis dibuat: {$dibuat} (kuota {$kapasitas} per slot, {$jumlahHari} hari ke depan).");

        return self::SUCCESS;
    }

    private function normalkan(string $jam): string
    {
        return strlen($jam) === 5 ? $jam.':00' : substr($jam, 0, 8);
    }
}
