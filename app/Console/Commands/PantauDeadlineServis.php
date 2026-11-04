<?php

namespace App\Console\Commands;

use App\Models\Notifikasi;
use App\Models\Pesanan;
use App\Services\DeadlineService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Materialisasi warning & overdue; command ini bukan sumber kebenaran (state dihitung
 * ulang dari `server_now`), hanya membukukan notifikasi/riwayat secara idempoten.
 */
class PantauDeadlineServis extends Command
{
    protected $signature = 'deadline:pantau
                            {--dry-run : Tampilkan kandidat tanpa menulis notifikasi/riwayat}
                            {--chunk=200 : Jumlah pesanan yang diproses per batch}';

    protected $description = 'Catat peristiwa deadline (warning/overdue) secara idempoten';

    /**
     * Batas jendela pencarian ke belakang; overdue yang lebih lama tetap terbaca dari API,
     * hanya notifikasinya yang tidak dibuat retroaktif.
     */
    private const JENDELA_HARI = 7;

    public function __construct(private DeadlineService $deadlineService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $serverNow = now();
        $dryRun = (bool) $this->option('dry-run');
        $ukuranBatch = max(1, (int) $this->option('chunk'));

        $this->info(sprintf(
            'Memindai deadline pada %s (%s).',
            $serverNow->toIso8601ZuluString(),
            config('app.business_timezone'),
        ));

        $jumlahWarning = 0;
        $jumlahOverdue = 0;
        $dipindai = 0;

        $this->kandidat($serverNow)->chunkById(
            $ukuranBatch,
            function ($daftar) use ($serverNow, $dryRun, &$jumlahWarning, &$jumlahOverdue, &$dipindai) {
                foreach ($daftar as $pesanan) {
                    $dicatat = $dryRun
                        ? $this->pratinjau($pesanan, $serverNow)
                        : $this->deadlineService->deteksiOverrun($pesanan, $serverNow);

                    foreach ($dicatat as $jenis) {
                        if ($jenis === Notifikasi::JENIS_OVERDUE) {
                            $jumlahOverdue++;
                        } elseif ($jenis === Notifikasi::JENIS_WARNING) {
                            $jumlahWarning++;
                        }
                    }

                    $dipindai++;
                }
            },
        );

        $this->tabelHasil($dipindai, $jumlahWarning, $jumlahOverdue, $dryRun);

        return self::SUCCESS;
    }

    /**
     * Pesanan non-terminal yang deadline-nya berada dalam jendela pantau;
     * memakai index `(status, target_selesai_at)`.
     *
     * @return Builder<Pesanan>
     */
    private function kandidat(Carbon $serverNow): Builder
    {
        return Pesanan::query()
            ->whereNotNull('target_selesai_at')
            ->whereNotIn('status', [
                Pesanan::STATUS_SELESAI,
                Pesanan::STATUS_DITOLAK,
                Pesanan::STATUS_DIBATALKAN,
            ])
            ->where('target_selesai_at', '>=', $serverNow->copy()->subDays(self::JENDELA_HARI));
    }

    /**
     * Hitung peristiwa yang AKAN dicatat, tanpa menulis apa pun.
     *
     * @return array<int, string>
     */
    private function pratinjau(Pesanan $pesanan, Carbon $serverNow): array
    {
        $countdown = $this->deadlineService->hitungCountdown($pesanan, $serverNow);

        if ($countdown === null) {
            return [];
        }

        $jenis = match ($countdown['state']) {
            DeadlineService::STATE_OVERDUE => Notifikasi::JENIS_OVERDUE,
            DeadlineService::STATE_WARNING => Notifikasi::JENIS_WARNING,
            default => null,
        };

        if ($jenis === null) {
            return [];
        }

        $kunci = Notifikasi::dedupeKey(
            $pesanan->id_pesanan,
            (int) $pesanan->deadline_version,
            $jenis,
        );

        return Notifikasi::where('dedupe_key', $kunci)->exists() ? [] : [$jenis];
    }

    private function tabelHasil(int $dipindai, int $warning, int $overdue, bool $dryRun): void
    {
        $this->newLine();

        $this->table(
            ['Keterangan', 'Jumlah'],
            [
                ['Pesanan dipindai', $dipindai],
                ['Peristiwa warning baru', $warning],
                ['Peristiwa overdue baru', $overdue],
            ],
        );

        if ($dryRun) {
            $this->warn('Mode dry-run: tidak ada notifikasi/riwayat yang ditulis.');

            return;
        }

        if ($warning === 0 && $overdue === 0) {
            $this->info('Tidak ada peristiwa deadline baru.');
        }
    }
}
