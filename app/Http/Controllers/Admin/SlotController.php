<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mekanik;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Support\WaktuBisnis;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

/**
 * Manajemen slot & jadwal servis. Slot tidak dibuat/dihapus di sini —
 * command `slot:buat-otomatis` yang menggenerate jadwal harian.
 */
class SlotController extends Controller
{
    /**
     * Preset filter tabel slot, urut dari masa lalu ke masa kini.
     * `dari`/`sampai` berisi offset hari (boleh negatif) atau nama batas khusus.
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

        // Penuh = kondisi turunan (terisi >= kapasitas), bukan status tersimpan.
        // whereDate() wajib: SQLite menyimpan DATE dengan jam 00:00:00, sehingga
        // whereBetween membuang slot di batas akhir rentang.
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
     * Hitung rentang dari preset, lalu rentang manual, lalu default.
     * Preset menang bila dikirim, karena admin baru saja mengklik tombolnya.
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
     * Satu-satunya tempat penanda tanggal diterjemahkan.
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

    public function update(Request $request, SlotJadwal $slot): JsonResponse
    {
        $validator = ValidatorFacade::make($request->all(), [
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'kuota' => ['required', 'integer', 'min:1', 'max:'.$this->kuotaMaksimal()],
            'status' => ['required', Rule::in([SlotJadwal::STATUS_DIBUKA, SlotJadwal::STATUS_DITUTUP])],
        ], [
            'jam_mulai.required' => 'Jam mulai wajib diisi.',
            'jam_mulai.date_format' => 'Format jam mulai tidak valid (contoh: 08:00).',
            'jam_selesai.required' => 'Jam selesai wajib diisi.',
            'jam_selesai.after' => 'Jam selesai harus lebih besar dari jam mulai.',
            'kuota.required' => 'Kuota wajib diisi.',
            'kuota.min' => 'Kuota minimal 1.',
            'kuota.max' => 'Kuota maksimal :max — sesuaikan dengan jumlah mekanik aktif.',
            'status.required' => 'Status slot wajib dipilih.',
            'status.in' => 'Status slot tidak valid.',
        ]);

        $validator->after(function (Validator $v) use ($request, $slot): void {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $masalah = $this->periksaPerubahanSlot($request, $slot);

            if ($masalah !== null) {
                $v->errors()->add($masalah['field'], $masalah['pesan']);
            }
        });

        $data = $validator->validate();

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

    /** Kuota maksimal diikat ke jumlah mekanik aktif (temuan BA #6). */
    private function kuotaMaksimal(): int
    {
        return max(1, Mekanik::where('aktif', true)->count());
    }

    /**
     * Samakan jam ke H:i:s agar perbandingan string setara dengan jam.
     * Input `<input type="time">` berformat H:i, sedangkan config memakai H:i:s.
     */
    private function normalkanJam(?string $jam): string
    {
        return substr_count((string) $jam, ':') === 1 ? $jam.':00' : (string) $jam;
    }

    /**
     * Jalankan lima penjagaan berurutan; yang pertama gagal langsung dipakai.
     *
     * @return array{field: string, pesan: string}|null
     */
    private function periksaPerubahanSlot(Request $request, SlotJadwal $slot): ?array
    {
        $jamMulai = $this->normalkanJam($request->input('jam_mulai'));
        $jamSelesai = $this->normalkanJam($request->input('jam_selesai'));

        return $this->masalahSlotLewat($slot)
            ?? $this->masalahJamSudahDipesan($slot, $jamMulai, $jamSelesai)
            ?? $this->masalahJamOperasional($jamMulai, $jamSelesai)
            ?? $this->masalahWaktuMulaiLampau($request, $slot)
            ?? $this->masalahKuotaTerisi($request, $slot)
            ?? $this->masalahTumpangTindih($jamMulai, $jamSelesai, $slot);
    }

    /** Slot yang waktunya sudah lewat tidak boleh diubah lagi. */
    private function masalahSlotLewat(SlotJadwal $slot): ?array
    {
        if ($slot->waktuMulai()->isAfter(WaktuBisnis::sekarang())) {
            return null;
        }

        return [
            'field' => 'jam_mulai',
            'pesan' => "Slot ini sudah lewat ({$slot->tanggal->format('d/m/Y')} "
                .substr($slot->jam_mulai, 0, 5).') dan jadwalnya tidak dapat diubah lagi.',
        ];
    }

    /** Jam slot yang sudah dipesan tidak boleh dipindah (temuan BA #3). */
    private function masalahJamSudahDipesan(SlotJadwal $slot, string $jamMulai, string $jamSelesai): ?array
    {
        $jamBerubah = $jamMulai !== $this->normalkanJam($slot->jam_mulai)
            || $jamSelesai !== $this->normalkanJam($slot->jam_selesai);

        if (! $jamBerubah || ! $slot->pesanan()->whereIn('status', Pesanan::STATUS_AKTIF)->exists()) {
            return null;
        }

        return [
            'field' => 'jam_mulai',
            'pesan' => 'Jam slot ini tidak dapat diubah karena sudah ada pesanan aktif. '
                .'Ubah kuota atau tutup slot, lalu buat slot baru bila perlu jam lain.',
        ];
    }

    /** Jam harus di dalam jam operasional bengkel (config app.jam_buka/jam_tutup). */
    private function masalahJamOperasional(string $jamMulai, string $jamSelesai): ?array
    {
        if ($jamMulai >= config('app.jam_buka') && $jamSelesai <= config('app.jam_tutup')) {
            return null;
        }

        return [
            'field' => 'jam_mulai',
            'pesan' => 'Jam operasional bengkel: '.substr(config('app.jam_buka'), 0, 5)
                .' s.d. '.substr(config('app.jam_tutup'), 0, 5).'.',
        ];
    }

    /** Waktu mulai slot harus masih di depan waktu bisnis sekarang. */
    private function masalahWaktuMulaiLampau(Request $request, SlotJadwal $slot): ?array
    {
        $mulai = WaktuBisnis::gabung($slot->tanggal, $request->input('jam_mulai'));

        if ($mulai->isAfter(WaktuBisnis::sekarang())) {
            return null;
        }

        return ['field' => 'jam_mulai', 'pesan' => 'Waktu mulai slot harus lebih besar dari waktu bisnis sekarang.'];
    }

    /** Kuota tidak boleh dikecilkan di bawah jumlah yang sudah terisi. */
    private function masalahKuotaTerisi(Request $request, SlotJadwal $slot): ?array
    {
        if ((int) $request->input('kuota') >= (int) $slot->terisi) {
            return null;
        }

        return [
            'field' => 'kuota',
            'pesan' => "Kuota tidak boleh lebih kecil dari jumlah yang sudah terisi ({$slot->terisi} mobil).",
        ];
    }

    /**
     * Cegah dua slot di tanggal sama saling menimpa rentang waktunya.
     * Perbandingan `jam_mulai` saja tidak cukup: 08–10 dan 09–11 juga bentrok.
     */
    private function masalahTumpangTindih(string $jamMulai, string $jamSelesai, SlotJadwal $slot): ?array
    {
        $bentrok = SlotJadwal::whereDate('tanggal', $slot->tanggal)
            ->where('id_slot', '!=', $slot->id_slot)
            ->get(['jam_mulai', 'jam_selesai'])
            ->contains(fn (SlotJadwal $lain) => $jamMulai < substr($lain->jam_selesai, 0, 5)
                && substr($lain->jam_mulai, 0, 5) < $jamSelesai);

        if (! $bentrok) {
            return null;
        }

        return [
            'field' => 'jam_mulai',
            'pesan' => 'Jam slot tumpang tindih dengan slot lain di tanggal ini. '
                .'Pilih rentang yang tidak saling menimpa.',
        ];
    }
}
