<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\JadwalPesanan;
use App\Models\Notifikasi;
use App\Models\Pesanan;
use App\Models\RiwayatStatus;
use App\Support\WaktuBisnis;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Deadline servis: countdown, penetapan, overrun, dan reschedule.
 *
 * Aturan inti (PRD fitur deadline § 3, § 4, § 6):
 * - Countdown adalah nilai TURUNAN — tidak ada status baru di tb_pesanan.
 * - Deadline adalah target informasi, bukan SLA yang memicu kompensasi.
 * - Setiap penetapan/reschedule membuat VERSI BARU; versi lama hanya ditutup
 *   (`berlaku_sampai_at`), tidak pernah ditimpa, agar riwayat dapat diaudit.
 * - Overrun tidak mengubah status bisnis apa pun.
 *
 * Seluruh timestamp disimpan UTC. `server_now` selalu dihitung server agar
 * jam perangkat tidak pernah menjadi sumber kebenaran.
 */
class DeadlineService
{
    public const STATE_NOT_APPLICABLE = 'not_applicable';

    public const STATE_PENDING = 'pending';

    public const STATE_NORMAL = 'normal';

    public const STATE_WARNING = 'warning';

    public const STATE_OVERDUE = 'overdue';

    public const STATE_COMPLETED = 'completed';

    /** Ambang merah bawaan bila admin tidak mengisi (keputusan PO no.3). */
    public const THRESHOLD_DEFAULT = 30;

    /** Batas atas ambang merah: 24 jam, mencegah salah ketik. */
    public const THRESHOLD_MAKS = 1440;

    /** Status pesanan yang masih boleh diubah deadline-nya. */
    private const STATUS_BOLEH_DEADLINE = [
        Pesanan::STATUS_DITERIMA,
        Pesanan::STATUS_DIKERJAKAN,
    ];

    public function __construct(private BookingService $bookingService) {}

    // ==================================================================
    // Pembacaan — countdown
    // ==================================================================

    /**
     * Hitung blok countdown untuk sebuah pesanan.
     *
     * Mengembalikan null bila pesanan belum punya deadline, sehingga mobile
     * menampilkan fallback informatif alih-alih countdown palsu (PRD § 4.2).
     *
     * @return array<string, mixed>|null
     */
    public function hitungCountdown(Pesanan $pesanan, ?Carbon $serverNow = null): ?array
    {
        $serverNow = $serverNow ?? now();

        if (! $pesanan->punyaDeadline()) {
            return null;
        }

        $target = $pesanan->target_selesai_at;
        $threshold = (int) ($pesanan->red_threshold_minutes ?? self::THRESHOLD_DEFAULT);

        // Selisih detik bertanda: positif = masih ada sisa, negatif = lewat.
        $selisihDetik = $serverNow->diffInSeconds($target, false);

        return [
            'target_selesai_at' => $target->clone()->utc()->toIso8601ZuluString(),
            'red_threshold_at' => $target->clone()->subMinutes($threshold)->utc()->toIso8601ZuluString(),
            'red_threshold_minutes' => $threshold,
            'deadline_version' => (int) $pesanan->deadline_version,
            'state' => $this->tentukanState($pesanan, $selisihDetik, $threshold),
            // Tidak pernah negatif — mobile boleh menguranginya untuk animasi.
            'remaining_seconds' => max(0, (int) $selisihDetik),
            'server_now' => $serverNow->clone()->utc()->toIso8601ZuluString(),
            'timezone' => config('app.business_timezone'),
        ];
    }

    /**
     * Tentukan state countdown dari status pesanan + sisa waktu (PRD § 3.2).
     *
     * @param  int  $selisihDetik  sisa detik; negatif berarti sudah lewat
     */
    public function tentukanState(Pesanan $pesanan, int $selisihDetik, int $threshold): string
    {
        // Pesanan yang sudah selesai tidak pernah kembali menjadi overdue.
        if ($pesanan->status === Pesanan::STATUS_SELESAI) {
            return self::STATE_COMPLETED;
        }

        // Ditolak/dibatalkan → deadline tidak lagi actionable.
        if (in_array($pesanan->status, [Pesanan::STATUS_DITOLAK, Pesanan::STATUS_DIBATALKAN], true)) {
            return self::STATE_NOT_APPLICABLE;
        }

        // Belum diterima admin → deadline belum relevan.
        if (! in_array($pesanan->status, self::STATUS_BOLEH_DEADLINE, true)) {
            return self::STATE_NOT_APPLICABLE;
        }

        // Overdue lebih dulu daripada `pending`: PRD § 3.1 mendefinisikan
        // overrun sebagai "waktu server melewati deadline sementara pesanan
        // belum terminal" — tanpa mensyaratkan pengerjaan sudah dimulai.
        // Kalau `pending` dicek lebih dulu, pesanan yang tidak pernah mulai
        // akan selamanya tampak menunggu dan overrun-nya tidak terdeteksi.
        if ($selisihDetik <= 0) {
            return self::STATE_OVERDUE;
        }

        // Deadline ada tetapi mekanik belum mulai mengerjakan.
        if ($pesanan->waktuMulaiAktual() === null) {
            return self::STATE_PENDING;
        }

        // Pengerjaan aktif — bandingkan sisa waktu dengan ambang merah.
        return $selisihDetik <= ($threshold * 60)
            ? self::STATE_WARNING
            : self::STATE_NORMAL;
    }

    /**
     * Saran target selesai dari total `estimasi_menit` layanan pesanan.
     *
     * PRD § 2.5 menegaskan estimasi layanan BUKAN deadline order. Karena itu
     * nilainya hanya dipakai sebagai SARAN nilai awal pada form admin — yang
     * tetap boleh diubah — bukan disimpan otomatis tanpa koreksi.
     */
    public function saranTargetSelesai(Pesanan $pesanan, ?Carbon $mulai = null): ?Carbon
    {
        $totalMenit = (int) $pesanan->detailLayanan()
            ->with('layanan')
            ->get()
            ->sum(fn ($detail) => (int) ($detail->layanan?->estimasi_menit ?? 0));

        if ($totalMenit <= 0) {
            return null;
        }

        return ($mulai ?? now())->copy()->addMinutes($totalMenit);
    }

    // ==================================================================
    // Penetapan deadline
    // ==================================================================

    /**
     * Tetapkan deadline pertama (versi 1) — satu transaksi (PRD § 6.1).
     *
     * @throws ApiException
     */
    public function setDeadline(
        Pesanan $pesanan,
        Carbon $target,
        ?int $threshold = null,
        ?int $idUser = null,
        ?string $idempotencyKey = null,
    ): JadwalPesanan {
        return $this->simpanVersi(
            pesanan: $pesanan,
            target: $target,
            threshold: $threshold ?? self::THRESHOLD_DEFAULT,
            jenis: JadwalPesanan::JENIS_INITIAL,
            alasan: null,
            expectedVersi: null,
            idUser: $idUser,
            idempotencyKey: $idempotencyKey,
        );
    }

    /**
     * Jadwalkan ulang deadline — tutup versi aktif, buat versi baru
     * (PRD § 6.2). Deadline lama tetap tersimpan di riwayat.
     *
     * @throws ApiException
     */
    public function reschedule(
        Pesanan $pesanan,
        Carbon $target,
        int $threshold,
        string $alasan,
        int $expectedVersi,
        ?int $idUser = null,
        ?string $idempotencyKey = null,
    ): JadwalPesanan {
        return $this->simpanVersi(
            pesanan: $pesanan,
            target: $target,
            threshold: $threshold,
            jenis: JadwalPesanan::JENIS_RESCHEDULE,
            alasan: $alasan,
            expectedVersi: $expectedVersi,
            idUser: $idUser,
            idempotencyKey: $idempotencyKey,
        );
    }

    /**
     * Inti penetapan & reschedule — dipakai bersama agar invariannya identik.
     *
     * Langkah (PRD § 6.1 & § 6.2):
     * 1. lock baris pesanan;
     * 2. idempotensi — key sama mengembalikan hasil lama, bukan versi ganda;
     * 3. validasi status, target, dan versi yang diharapkan;
     * 4. tutup versi aktif, insert versi baru;
     * 5. update snapshot di tb_pesanan;
     * 6. tulis riwayat + notifikasi.
     *
     * @throws ApiException
     */
    private function simpanVersi(
        Pesanan $pesanan,
        Carbon $target,
        int $threshold,
        string $jenis,
        ?string $alasan,
        ?int $expectedVersi,
        ?int $idUser,
        ?string $idempotencyKey,
    ): JadwalPesanan {
        $target = $target->copy()->utc();

        return DB::transaction(function () use (
            $pesanan, $target, $threshold, $jenis, $alasan, $expectedVersi, $idUser, $idempotencyKey
        ) {
            // Kunci baris agar dua request bersamaan tidak membuat dua versi.
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();

            // Idempotensi: retry dengan key yang sama tidak menggandakan apa pun.
            if ($idempotencyKey !== null) {
                $adaSebelumnya = $segar->jadwalPesanan()
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($adaSebelumnya !== null) {
                    return $adaSebelumnya;
                }
            }

            $this->pastikanBolehDiubah($segar);
            $this->pastikanTargetValid($segar, $target);

            // Reschedule wajib memundurkan target (keputusan PO no.6),
            // kecuali untuk penetapan pertama.
            if ($jenis === JadwalPesanan::JENIS_RESCHEDULE) {
                $this->pastikanTargetMemundurkan($segar, $target);
            }

            // Reschedule: pastikan tidak ada yang mengubah deadline lebih dulu.
            if ($expectedVersi !== null && (int) $segar->deadline_version !== $expectedVersi) {
                throw new ApiException(
                    'Deadline sudah diubah oleh proses lain. Muat ulang data terbaru.',
                    'DEADLINE_CONFLICT',
                    409,
                    ['kode' => 'DEADLINE_CONFLICT', 'versi_terkini' => (int) $segar->deadline_version],
                );
            }

            $versiBaru = ((int) $segar->deadline_version) + 1;
            $targetLama = $segar->target_selesai_at;

            // Penetapan ulang (bukan reschedule) pada pesanan yang sudah punya
            // deadline dicatat sebagai koreksi manual, bukan `initial` lagi.
            $jenisTercatat = ($jenis === JadwalPesanan::JENIS_INITIAL && $versiBaru > 1)
                ? JadwalPesanan::JENIS_MANUAL
                : $jenis;

            // Tutup versi aktif sebelumnya (bila ada) — riwayat tidak dihapus.
            $segar->jadwalPesanan()->aktif()->update(['berlaku_sampai_at' => now()]);

            $jadwal = $segar->jadwalPesanan()->create([
                'versi' => $versiBaru,
                'target_selesai_at' => $target,
                'red_threshold_minutes' => $threshold,
                'berlaku_mulai_at' => now(),
                'berlaku_sampai_at' => null,
                'jenis_perubahan' => $jenisTercatat,
                'alasan' => $alasan,
                'idempotency_key' => $idempotencyKey,
                'dibuat_oleh' => $idUser,
            ]);

            // Snapshot deadline aktif pada pesanan.
            $segar->update([
                'target_selesai_at' => $target,
                'red_threshold_minutes' => $threshold,
                'deadline_version' => $versiBaru,
                // Versi baru membatalkan penanda overrun versi sebelumnya.
                'overdue_detected_at' => null,
            ]);

            $this->catatRiwayatDeadline($segar, $jenisTercatat, $targetLama, $target, $threshold, $alasan, $idUser);

            if ($jenis === JadwalPesanan::JENIS_RESCHEDULE) {
                $this->kirimNotifikasi(
                    $segar,
                    Notifikasi::JENIS_RESCHEDULED,
                    'Jadwal Servis Disesuaikan',
                    "Perkiraan selesai pesanan {$segar->kode_pesanan} disesuaikan menjadi "
                        ."{$this->formatBusinessTime($target)}. Alasan: {$alasan}",
                );
            }

            return $jadwal;
        });
    }

    /**
     * Catat peristiwa deadline ke tb_riwayat_status.
     *
     * Memakai BookingService::catatRiwayat agar format riwayat tetap identik
     * dengan yang ditulis sisi lain, lalu melengkapi `jenis_peristiwa` dan
     * `metadata` sebagai detail domain deadline (PRD § 7.2).
     */
    private function catatRiwayatDeadline(
        Pesanan $pesanan,
        string $jenis,
        ?Carbon $targetLama,
        Carbon $targetBaru,
        int $threshold,
        ?string $alasan,
        ?int $idUser,
    ): void {
        $adalahReschedule = $jenis === JadwalPesanan::JENIS_RESCHEDULE;

        $keterangan = $adalahReschedule
            ? "Deadline servis dijadwalkan ulang menjadi {$this->formatBusinessTime($targetBaru)}."
            : "Deadline servis ditetapkan pada {$this->formatBusinessTime($targetBaru)}.";

        if ($alasan !== null) {
            $keterangan .= " Alasan: {$alasan}";
        }

        $riwayat = $this->bookingService->catatRiwayat($pesanan, $pesanan->status, $idUser, $keterangan);

        $riwayat->update([
            'jenis_peristiwa' => $adalahReschedule
                ? RiwayatStatus::PERISTIWA_DEADLINE_RESCHEDULED
                : RiwayatStatus::PERISTIWA_DEADLINE_SET,
            'metadata' => [
                'deadline_version' => (int) $pesanan->deadline_version,
                'target_lama' => $targetLama?->clone()->utc()->toIso8601ZuluString(),
                'target_baru' => $targetBaru->clone()->utc()->toIso8601ZuluString(),
                'red_threshold_minutes' => $threshold,
                'alasan' => $alasan,
                'sumber' => $idUser === null ? 'system' : 'admin',
            ],
        ]);
    }

    // ==================================================================
    // Deteksi overrun — dipakai scheduler
    // ==================================================================

    /**
     * Materialisasi peristiwa warning/overdue untuk satu pesanan.
     *
     * Idempoten lewat `dedupe_key`: satu peristiwa per versi deadline hanya
     * menghasilkan satu notifikasi walau dipanggil berulang (PRD § 4.3).
     *
     * @return array<int, string> jenis peristiwa yang BARU dicatat
     */
    public function deteksiOverrun(Pesanan $pesanan, ?Carbon $serverNow = null): array
    {
        $serverNow = $serverNow ?? now();
        $countdown = $this->hitungCountdown($pesanan, $serverNow);

        if ($countdown === null) {
            return [];
        }

        $versi = (int) $countdown['deadline_version'];
        $dicatat = [];

        if ($countdown['state'] === self::STATE_OVERDUE) {
            if ($this->kirimNotifikasi(
                $pesanan,
                Notifikasi::JENIS_OVERDUE,
                'Servis Melewati Perkiraan',
                "Pesanan {$pesanan->kode_pesanan} telah melewati perkiraan waktu selesai. "
                    .'Kami mohon maaf atas keterlambatannya; perkembangan akan segera kami kabari.',
            )) {
                $dicatat[] = Notifikasi::JENIS_OVERDUE;

                $this->catatRiwayatSistem(
                    $pesanan,
                    RiwayatStatus::PERISTIWA_DEADLINE_OVERDUE,
                    'Pengerjaan melewati perkiraan waktu selesai.',
                    $versi,
                );

                // Penanda materialisasi; state sebenarnya tetap dihitung ulang.
                $pesanan->update(['overdue_detected_at' => $serverNow]);
            }
        } elseif ($countdown['state'] === self::STATE_WARNING) {
            if ($this->kirimNotifikasi(
                $pesanan,
                Notifikasi::JENIS_WARNING,
                'Servis Segera Selesai',
                "Pesanan {$pesanan->kode_pesanan} sedang dalam tahap akhir pengerjaan.",
            )) {
                $dicatat[] = Notifikasi::JENIS_WARNING;

                $this->catatRiwayatSistem(
                    $pesanan,
                    RiwayatStatus::PERISTIWA_DEADLINE_WARNING,
                    'Pengerjaan memasuki ambang batas waktu.',
                    $versi,
                );
            }
        }

        return $dicatat;
    }

    /**
     * Riwayat untuk peristiwa yang dipicu sistem (bukan aksi admin).
     */
    private function catatRiwayatSistem(Pesanan $pesanan, string $peristiwa, string $keterangan, int $versi): void
    {
        $riwayat = $this->bookingService->catatRiwayat($pesanan, $pesanan->status, null, $keterangan);

        $riwayat->update([
            'jenis_peristiwa' => $peristiwa,
            'metadata' => [
                'deadline_version' => $versi,
                'sumber' => 'system',
            ],
        ]);
    }

    // ==================================================================
    // Helper
    // ==================================================================

    /**
     * Pastikan status pesanan masih boleh menerima perubahan deadline.
     *
     * @throws ApiException
     */
    private function pastikanBolehDiubah(Pesanan $pesanan): void
    {
        if ($pesanan->statusTerminal()) {
            throw new ApiException(
                "Pesanan {$pesanan->kode_pesanan} sudah berstatus {$pesanan->status} "
                    .'dan tidak dapat diubah deadline-nya.',
                'PESANAN_TERMINAL',
                409,
                ['kode' => 'PESANAN_TERMINAL', 'status_saat_ini' => $pesanan->status],
            );
        }

        if (! in_array($pesanan->status, self::STATUS_BOLEH_DEADLINE, true)) {
            throw new ApiException(
                'Deadline hanya dapat ditetapkan pada pesanan yang sudah diterima. '
                    ."Pesanan {$pesanan->kode_pesanan} berstatus {$pesanan->status}.",
                'DEADLINE_NOT_ALLOWED',
                422,
                ['kode' => 'DEADLINE_NOT_ALLOWED'],
            );
        }
    }

    /**
     * Pastikan target berada di masa depan (PRD § 4.1).
     *
     * @throws ApiException
     */
    private function pastikanTargetValid(Pesanan $pesanan, Carbon $target): void
    {
        if ($target->lessThanOrEqualTo(now())) {
            throw new ApiException(
                'Target selesai harus berada di waktu yang akan datang.',
                'DEADLINE_INVALID',
                422,
                ['kode' => 'DEADLINE_INVALID'],
            );
        }

        // PRD § 4.1: bila pengerjaan sudah dimulai, target harus setelah
        // waktu mulai aktual — bukan sekadar setelah `now()`.
        $mulai = $pesanan->waktuMulaiAktual();

        if ($mulai !== null && $target->lessThanOrEqualTo($mulai)) {
            throw new ApiException(
                'Target selesai harus setelah waktu mulai pengerjaan '
                    ."({$this->formatBusinessTime($mulai)}).",
                'DEADLINE_INVALID',
                422,
                ['kode' => 'DEADLINE_INVALID'],
            );
        }
    }

    /**
     * Reschedule wajib memundurkan, bukan memajukan (keputusan PO no.6).
     *
     * Dipanggil hanya pada jalur reschedule, bukan penetapan pertama.
     *
     * @throws ApiException
     */
    private function pastikanTargetMemundurkan(Pesanan $pesanan, Carbon $target): void
    {
        $targetLama = $pesanan->target_selesai_at;

        if ($targetLama !== null && $target->lessThanOrEqualTo($targetLama)) {
            throw new ApiException(
                'Target selesai baru harus lebih besar dari deadline sebelumnya '
                    ."({$this->formatBusinessTime($targetLama)}).",
                'DEADLINE_INVALID',
                422,
                ['kode' => 'DEADLINE_INVALID'],
            );
        }
    }

    private function formatBusinessTime(Carbon $value): string
    {
        return WaktuBisnis::tampil($value)->translatedFormat('d M Y, H:i');
    }

    /**
     * Kirim notifikasi dengan `dedupe_key` — idempoten.
     *
     * @return bool true bila notifikasi baru benar-benar dibuat
     */
    private function kirimNotifikasi(
        Pesanan $pesanan,
        string $jenis,
        string $judul,
        string $pesan,
    ): bool {
        $key = Notifikasi::dedupeKey(
            $pesanan->id_pesanan,
            (int) $pesanan->deadline_version,
            $jenis,
        );

        // Unique index pada dedupe_key adalah pengaman terakhir; pemeriksaan
        // ini yang membuat pemanggilan berulang tidak menggandakan notifikasi.
        if (Notifikasi::where('dedupe_key', $key)->exists()) {
            return false;
        }

        $pesanan->notifikasi()->create([
            'judul' => $judul,
            'jenis' => $jenis,
            'dedupe_key' => $key,
            'pesan' => $pesan,
            'data' => [
                'kode_pesanan' => $pesanan->kode_pesanan,
                'deadline_version' => (int) $pesanan->deadline_version,
                'state' => $jenis,
            ],
            'waktu_kirim' => now(),
            'dibaca' => false,
        ]);

        return true;
    }
}
