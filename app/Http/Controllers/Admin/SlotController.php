<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSlotRequest;
use App\Models\SlotJadwal;
use App\Support\WaktuBisnis;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Manajemen slot & jadwal servis.
 *
 * Slot TIDAK dibuat atau dihapus dari halaman ini. Jadwal harian digenerate
 * otomatis oleh command `slot:buat-otomatis` (00:00 WIB) dari jumlah + durasi
 * template di config, sehingga owner tidak pernah menambah slot manual.
 * Admin hanya:
 *   1. mengedit kuota / jam slot, dan
 *   2. membuka atau menutup slot.
 *
 * Slot yang dibuka adalah prasyarat booking dari aplikasi mobile —
 * pelanggan hanya bisa memesan slot yang lolos gate (konsep_api.md § 1.4).
 */
class SlotController extends Controller
{
    /**
     * Rentang waktu siap pakai pada filter tabel slot.
     *
     * Preset didefinisikan sekali di sini supaya UI dan controller memakai
     * definisi yang sama — tidak ada duplikasi logika tanggal.
     *
     * Urutannya sengaja dari masa lalu ke masa kini. Preset ke depan
     * (besok, 7 hari, bulan ini) sengaja TIDAK disediakan: command
     * `slot:buat-otomatis` hanya mengisi hari yang sedang berjalan, jadi
     * rentang mendatang selalu kosong dan hanya membingungkan admin.
     *
     * `dari`/`sampai` berisi offset hari (boleh negatif) atau nama batas
     * khusus yang diterjemahkan `batasRentang()`.
     */
    private const PRESET = [
        'semua-riwayat' => ['label' => 'Semua Riwayat', 'dari' => 'awal-data', 'sampai' => 'akhir-data'],
        'bulan-lalu' => ['label' => 'Bulan Lalu', 'dari' => 'awal-bulan-lalu', 'sampai' => 'akhir-bulan-lalu'],
        '7-hari-terakhir' => ['label' => '7 Hari Terakhir', 'dari' => -6, 'sampai' => 0],
        'kemarin' => ['label' => 'Kemarin', 'dari' => -1, 'sampai' => -1],
        'hari-ini' => ['label' => 'Hari Ini', 'dari' => 0, 'sampai' => 0],
    ];

    public function index(Request $request): View
    {
        // Rentang default memakai kalender bisnis (WIB), bukan `today()` yang
        // berbasis UTC — antara 00:00–07:00 WIB keduanya berbeda hari.
        $hariIni = WaktuBisnis::hariIni();

        $presetAktif = $request->query('preset');
        $status = $request->query('status');

        // Filter berasal dari link/URL yang bisa diketik manual, jadi nilai asing
        // diabaikan (bukan error) — tabel kembali ke rentang default.
        if (! is_string($presetAktif) || ! isset(self::PRESET[$presetAktif])) {
            $presetAktif = null;
        }

        if (! in_array($status, [SlotJadwal::STATUS_DIBUKA, SlotJadwal::STATUS_DITUTUP, 'penuh'], true)) {
            $status = null;
        }

        [$dari, $sampai] = $this->tentukanRentang($request, $hariIni, $presetAktif);

        // Rentang terbalik ditukar agar tabel tidak kosong tanpa penjelasan.
        if ($sampai->lt($dari)) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        // Penuh = kondisi turunan (terisi >= kapasitas), bukan status
        // tersimpan — disaring lewat perbandingan kolom.
        //
        // whereDate() dipakai, BUKAN whereBetween('tanggal', [...]): driver
        // menyimpan kolom DATE dengan cara berbeda — MySQL `2026-09-29`,
        // SQLite `2026-09-29 00:00:00`. Perbandingan antara pada SQLite akan
        // membuang slot di batas akhir rentang, sehingga tabel tampak kosong
        // walau datanya ada.
        $slot = SlotJadwal::query()
            ->whereDate('tanggal', '>=', $dari->toDateString())
            ->whereDate('tanggal', '<=', $sampai->toDateString())
            ->when($status === SlotJadwal::STATUS_DIBUKA, fn ($q) => $q->where('status', SlotJadwal::STATUS_DIBUKA))
            ->when($status === SlotJadwal::STATUS_DITUTUP, fn ($q) => $q->where('status', SlotJadwal::STATUS_DITUTUP))
            ->when($status === 'penuh', fn ($q) => $q->whereColumn('terisi', '>=', 'kapasitas'))
            ->orderBy('tanggal')
            ->orderBy('jam_mulai')
            ->get();

        $dibuka = $slot->where('status', SlotJadwal::STATUS_DIBUKA)->count();

        return view('schedule.index', [
            'slot' => $slot,
            'ringkasanSlot' => [
                'total_slot' => $slot->count(),
                'slot_dibuka' => $dibuka,
                'slot_ditutup' => $slot->count() - $dibuka,
                'total_kuota' => (int) $slot->sum('kapasitas'),
                'total_terisi' => (int) $slot->sum('terisi'),
                'total_sisa' => (int) $slot->sum(fn (SlotJadwal $s) => $s->sisa_kuota),
            ],
            'rentang' => [
                'dari' => $dari->format('Y-m-d'),
                'sampai' => $sampai->format('Y-m-d'),
                'label' => $dari->translatedFormat('d M Y').' – '.$sampai->translatedFormat('d M Y'),
            ],
            'preset' => $presetAktif,
            'presetTersedia' => collect(self::PRESET)->map(fn ($p) => $p['label'])->all(),
            'statusFilter' => $status,
        ]);
    }

    /**
     * Hitung tanggal awal & akhir dari preset atau input rentang manual.
     *
     * Urutan prioritas: preset → rentang manual (`dari`/`sampai`) → default.
     * Rentang manual sengaja mengalahkan preset kosong, tapi preset menang
     * bila keduanya dikirim (admin baru saja mengklik tombol preset).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function tentukanRentang(Request $request, Carbon $hariIni, ?string $presetAktif): array
    {
        if ($presetAktif !== null && isset(self::PRESET[$presetAktif])) {
            $aturan = self::PRESET[$presetAktif];

            return [
                $this->batasRentang($aturan['dari'], $hariIni),
                $this->batasRentang($aturan['sampai'], $hariIni),
            ];
        }

        $manual = $request->filled('dari') || $request->filled('sampai');

        if ($manual) {
            // Tanggal dari URL bisa salah ketik; nilai tak berformat Y-m-d
            // diabaikan agar Carbon::parse tidak melempar error 500.
            $dari = $this->tanggalValid($request->query('dari'))
                ? Carbon::createFromFormat('Y-m-d', (string) $request->query('dari'))->startOfDay()
                : $hariIni->copy();
            $sampai = $this->tanggalValid($request->query('sampai'))
                ? Carbon::createFromFormat('Y-m-d', (string) $request->query('sampai'))->startOfDay()
                : $hariIni->copy()->addDays(6);

            return [$dari, $sampai];
        }

        // Default: hari ini sampai 6 hari ke depan.
        return [$hariIni->copy(), $hariIni->copy()->addDays(6)];
    }

    /** Apakah nilai berupa tanggal berformat Y-m-d yang sah. */
    private function tanggalValid(mixed $nilai): bool
    {
        return is_string($nilai)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $nilai) === 1
            && Carbon::hasFormat($nilai, 'Y-m-d');
    }

    /**
     * Ubah penanda preset (offset hari atau nama batas) menjadi tanggal.
     *
     * Satu-satunya tempat penanda tanggal diterjemahkan, supaya penambah
     * preset baru cukup menambah satu baris di `match`, bukan mengubah
     * percabangan di `tentukanRentang()`.
     */
    private function batasRentang(string|int $nilai, Carbon $hariIni): Carbon
    {
        return match ($nilai) {
            'awal-data' => $this->tanggalDataPertama(),
            'akhir-data' => $this->tanggalDataTerakhir(),
            // NoOverflow: 31 Maret dikurangi sebulan harus jatuh di 28/29
            // Februari, bukan melompat ke 3 Maret.
            'awal-bulan-lalu' => $hariIni->copy()->subMonthNoOverflow()->startOfMonth(),
            'akhir-bulan-lalu' => $hariIni->copy()->subMonthNoOverflow()->endOfMonth(),
            default => $hariIni->copy()->addDays((int) $nilai),
        };
    }

    /** Tanggal slot paling awal yang tersimpan; hari ini bila tabel kosong. */
    private function tanggalDataPertama(): Carbon
    {
        $tanggal = SlotJadwal::query()->min('tanggal');

        return $tanggal ? Carbon::parse($tanggal) : WaktuBisnis::hariIni();
    }

    /** Tanggal slot paling akhir yang tersimpan; hari ini bila tabel kosong. */
    private function tanggalDataTerakhir(): Carbon
    {
        $tanggal = SlotJadwal::query()->max('tanggal');

        return $tanggal ? Carbon::parse($tanggal) : WaktuBisnis::hariIni();
    }

    public function update(UpdateSlotRequest $request, SlotJadwal $slot): JsonResponse
    {
        $data = $request->validated();

        // Kuota tidak boleh dikecilkan di bawah jumlah yang sudah terpakai.
        if ($data['kuota'] < $slot->terisi) {
            return response()->json([
                'status' => 'error',
                'message' => "Kuota tidak boleh kurang dari {$slot->terisi} slot yang sudah terisi.",
            ], 422);
        }

        $slot->update([
            'jam_mulai' => $data['jam_mulai'],
            'jam_selesai' => $data['jam_selesai'],
            'kapasitas' => $data['kuota'],
            'status' => $data['status'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => "Slot {$slot->jam_mulai}–{$slot->jam_selesai} pada "
                ."{$slot->tanggal->format('d/m/Y')} berhasil diperbarui.",
        ]);
    }

    /**
     * Buka/tutup slot tanpa menghapusnya — data booking yang sudah
     * terdaftar tetap aman.
     */
    public function toggle(SlotJadwal $slot): JsonResponse
    {
        $slot->update([
            'status' => $slot->status === SlotJadwal::STATUS_DIBUKA
                ? SlotJadwal::STATUS_DITUTUP
                : SlotJadwal::STATUS_DIBUKA,
        ]);

        $label = $slot->status === SlotJadwal::STATUS_DIBUKA ? 'dibuka' : 'ditutup';

        return response()->json([
            'status' => 'success',
            'message' => 'Status slot berhasil diperbarui menjadi '.strtoupper($label).'.',
        ]);
    }
}
