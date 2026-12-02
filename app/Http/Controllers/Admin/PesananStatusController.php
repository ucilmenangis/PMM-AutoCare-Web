<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mekanik;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use App\Models\RiwayatStatus;
use App\Services\BookingService;
use App\Services\DeadlineService;
use App\Services\GaransiService;
use App\Services\PemeriksaanService;
use App\Services\PenugasanMekanikService;
use App\Services\PersetujuanTambahanService;
use App\Support\ValidasiNama;
use App\Support\WaktuBisnis;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Aksi perubahan status pesanan: terima, tolak, kerjakan, selesai, dan
 * jadwal ulang deadline; riwayat & notifikasi ditulis lewat BookingService.
 */
class PesananStatusController extends Controller
{
    public function cekOke(Request $request, Pesanan $pesanan, PemeriksaanService $pemeriksaan): JsonResponse
    {
        $pemeriksaan->putuskan($pesanan, $request->user()->id_user);

        return response()->json(['status' => 'success', 'message' => 'Mobil dinyatakan oke.']);
    }

    public function cekBermasalah(Request $request, Pesanan $pesanan, PemeriksaanService $pemeriksaan): JsonResponse
    {
        $request->merge(['alasan' => ValidasiNama::rapikan($request->input('alasan'))]);
        $data = $request->validate(['alasan' => ['required', 'string', 'min:10', 'max:255', 'regex:'.ValidasiNama::POLA]], [
            'alasan.required' => 'Tulis apa yang masih bermasalah.',
            'alasan.min' => 'Alasan minimal 10 karakter.',
        ]);
        $pemeriksaan->putuskan($pesanan, $request->user()->id_user, $data['alasan']);

        return response()->json(['status' => 'success', 'message' => 'Pesanan kembali dikerjakan.']);
    }

    public function __construct(
        private BookingService $bookingService,
        private DeadlineService $deadlineService,
        private PenugasanMekanikService $penugasan,
        private PersetujuanTambahanService $persetujuan,
    ) {}

    /** Terima pesanan + tugaskan mekanik + (opsional) tetapkan deadline. */
    public function terima(Request $request, Pesanan $pesanan): JsonResponse
    {
        if ($tolak = $this->masalahPenerimaan($pesanan)) {
            return $tolak;
        }

        $data = $this->validasiTerima($request, $pesanan);

        DB::transaction(fn () => $this->simpanPenerimaan($request, $pesanan, $data));

        return response()->json([
            'status' => 'success',
            'message' => $data['target_selesai_at'] !== null || $data['durasi_target_menit'] !== null
                ? 'Pesanan berhasil diterima, mekanik ditugaskan, dan deadline servis ditetapkan.'
                : 'Pesanan berhasil diterima dan mekanik telah ditugaskan.',
        ]);
    }

    /** Hanya pesanan berstatus menunggu yang jadwalnya belum lewat yang bisa diterima. */
    private function masalahPenerimaan(Pesanan $pesanan): ?JsonResponse
    {
        if ($pesanan->status !== Pesanan::STATUS_MENUNGGU) {
            return $this->tolakAksi(
                "Pesanan {$pesanan->kode_pesanan} sudah berstatus {$pesanan->status} dan tidak dapat diterima lagi."
            );
        }

        if (! $pesanan->slotSudahBerakhir()) {
            return null;
        }

        return $this->tolakAksi(
            "Jadwal servis pesanan {$pesanan->kode_pesanan} sudah berakhir. "
            .'Gunakan Tolak, lalu minta pelanggan membuat pesanan baru.'
        );
    }

    /**
     * Isi transaksi penerimaan: ubah status, catat penugasan & riwayat,
     * kirim notifikasi, lalu set deadline bila durasinya diisi.
     *
     * @param  array{id_mekanik:int, id_mekanik_pembantu:array<int, int>, target_selesai_at:Carbon|null, durasi_target_menit:int|null, red_threshold_minutes:int|null}  $data
     */
    private function simpanPenerimaan(Request $request, Pesanan $pesanan, array $data): void
    {
        // Tim 1 sampai 3 mekanik; tiap mekanik tidak boleh bentrok di slot yang sama.
        $this->penugasan->tugaskanTim($pesanan, $data['id_mekanik'], $data['id_mekanik_pembantu'], $request->user()->id_user);

        $pesanan->update(['status' => Pesanan::STATUS_DITERIMA]);

        $this->bookingService->catatRiwayat(
            $pesanan,
            Pesanan::STATUS_DITERIMA,
            $request->user()->id_user,
            'Pesanan diverifikasi dan mekanik telah ditugaskan.',
        );

        $this->kirimNotifikasi(
            $pesanan,
            'Pesanan Diterima',
            "Pesanan {$pesanan->kode_pesanan} Anda telah diterima dan mekanik telah ditugaskan.",
        );

        // Deadline opsional: tanggal (target akhir jam tutup) atau durasi menit
        // jalur lama. Hitung mundur mulai saat mobil dijadwalkan datang, supaya
        // pesanan besok tidak lewat target hari ini.
        if ($data['target_selesai_at'] !== null) {
            $this->deadlineService->setDeadline(
                pesanan: $pesanan,
                target: $data['target_selesai_at']->utc(),
                threshold: $data['red_threshold_minutes'],
                idUser: $request->user()->id_user,
            );
        } elseif ($data['durasi_target_menit'] !== null) {
            $dasar = $this->dasarProses($pesanan);

            $this->deadlineService->setDeadline(
                pesanan: $pesanan,
                target: $dasar->addMinutes($data['durasi_target_menit'])->utc(),
                threshold: $data['red_threshold_minutes'],
                idUser: $request->user()->id_user,
            );
        }
    }

    /** Tolak pesanan + kembalikan kuota slotnya. */
    public function tolak(Request $request, Pesanan $pesanan): JsonResponse
    {
        if ($pesanan->status !== Pesanan::STATUS_MENUNGGU) {
            return $this->tolakAksi(
                "Pesanan {$pesanan->kode_pesanan} sudah berstatus {$pesanan->status} dan tidak dapat ditolak."
            );
        }

        $request->merge(['keterangan' => ValidasiNama::rapikan($request->input('keterangan'))]);

        $data = $request->validate([
            'keterangan' => ['required', 'string', 'min:5', 'max:1000', 'regex:'.ValidasiNama::POLA],
        ], [
            'keterangan.required' => 'Harap isi alasan penolakan pesanan.',
            'keterangan.min' => 'Alasan penolakan minimal :min karakter agar jelas bagi pelanggan.',
            'keterangan.max' => 'Alasan penolakan maksimal :max karakter.',
            'keterangan.regex' => 'Alasan penolakan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
        ]);

        $keterangan = $data['keterangan'];

        DB::transaction(function () use ($request, $pesanan, $keterangan) {
            $pesanan->update([
                'status' => Pesanan::STATUS_DITOLAK,
                'alasan_tolak' => $keterangan,
            ]);

            $this->kembalikanKuota($pesanan);

            $this->bookingService->catatRiwayat(
                $pesanan,
                Pesanan::STATUS_DITOLAK,
                $request->user()->id_user,
                $keterangan,
            );

            $this->kirimNotifikasi(
                $pesanan,
                'Pesanan Ditolak',
                "Mohon maaf, pesanan {$pesanan->kode_pesanan} tidak dapat kami proses. {$keterangan}",
            );
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Pesanan telah ditolak dan kuota slot dikembalikan.',
        ]);
    }

    /** Jadwalkan ulang deadline servis. */
    public function rescheduleDeadline(Request $request, Pesanan $pesanan): JsonResponse
    {
        $request->merge(['alasan' => ValidasiNama::rapikan($request->input('alasan'))]);

        $data = $request->validate([
            'target_selesai_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'red_threshold_minutes' => ['nullable', 'integer', 'min:1', 'max:'.DeadlineService::THRESHOLD_MAKS],
            'alasan' => ['required', 'string', 'min:10', 'max:500', 'regex:'.ValidasiNama::POLA],
            'expected_deadline_version' => ['required', 'integer', 'min:1'],
        ], [
            'target_selesai_at.date_format' => 'Target selesai harus berformat YYYY-MM-DDTHH:MM.',
            'target_selesai_at.required' => 'Target selesai baru wajib diisi.',
            'red_threshold_minutes.min' => 'Ambang merah minimal :min menit.',
            'red_threshold_minutes.max' => 'Ambang merah maksimal :max menit.',
            'alasan.required' => 'Alasan penjadwalan ulang wajib diisi agar pelanggan memahami konteksnya.',
            'alasan.min' => 'Alasan penjadwalan ulang minimal :min karakter.',
            'alasan.max' => 'Alasan maksimal :max karakter.',
            'alasan.regex' => 'Alasan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
            'expected_deadline_version.required' => 'Versi deadline tidak terbaca, muat ulang halaman.',
        ]);

        // Target baru harus di masa depan (pengecekan lintas-field).
        if (! WaktuBisnis::parseWebDateTime($data['target_selesai_at'])->isAfter(now())) {
            throw ValidationException::withMessages([
                'target_selesai_at' => 'Target selesai baru harus berada di waktu yang akan datang.',
            ]);
        }

        $jadwal = $this->deadlineService->reschedule(
            pesanan: $pesanan,
            target: WaktuBisnis::parseWebDateTime($data['target_selesai_at']),
            threshold: $data['red_threshold_minutes'] ?? DeadlineService::THRESHOLD_DEFAULT,
            alasan: $data['alasan'],
            expectedVersi: (int) $data['expected_deadline_version'],
            idUser: $request->user()->id_user,
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Deadline servis dijadwalkan ulang menjadi '
                .WaktuBisnis::tampil($jadwal->target_selesai_at)->translatedFormat('d M Y, H:i').'.',
        ]);
    }

    /**
     * Tandai pesanan mulai dikerjakan. Tahap antara setelah diterima, agar
     * `waktu_mulai` terisi dan pelanggan melihat progres di mobile.
     */
    public function kerjakan(Request $request, Pesanan $pesanan): JsonResponse
    {
        if ($pesanan->status !== Pesanan::STATUS_DITERIMA) {
            return $this->tolakAksi(
                "Pesanan {$pesanan->kode_pesanan} sudah berstatus {$pesanan->status}. "
                .'Hanya pesanan yang baru diterima yang dapat mulai dikerjakan.'
            );
        }

        if ($pesanan->menungguKedatangan()) {
            return $this->tolakAksi('Catat kedatangan mobil dulu sebelum mulai mengerjakan.');
        }

        $menunggu = $this->persetujuan->jumlahMenunggu($pesanan);
        if ($menunggu > 0) {
            return $this->tolakAksi(
                "Masih ada {$menunggu} jasa atau sparepart yang menunggu persetujuan pelanggan. "
                .'Tunggu jawaban pelanggan atau batalkan item tersebut sebelum mulai mengerjakan.'
            );
        }

        if (! $this->persetujuan->adaDisetujui($pesanan)) {
            return $this->tolakAksi(
                "Pesanan {$pesanan->kode_pesanan} belum memiliki jasa atau sparepart yang disetujui pelanggan. "
                .'Catat estimasi, lalu tunggu pelanggan menyetujui minimal satu item sebelum mulai mengerjakan.'
            );
        }

        if ($alasan = $this->penugasan->alasanTimBelumSiap($pesanan)) {
            return $this->tolakAksi($alasan);
        }

        $berhasil = DB::transaction(function () use ($request, $pesanan) {
            $pesanan = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();
            if ($pesanan->status !== Pesanan::STATUS_DITERIMA || $pesanan->datang_at === null) {
                return false;
            }
            $pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);

            $pesanan->pengerjaan()
                ->whereNull('waktu_mulai')
                ->update(['waktu_mulai' => now()]);

            $this->bookingService->catatRiwayat(
                $pesanan,
                Pesanan::STATUS_DIKERJAKAN,
                $request->user()->id_user,
                'Mekanik mulai mengerjakan kendaraan.',
            );

            $this->kirimNotifikasi(
                $pesanan,
                'Servis Sedang Dikerjakan',
                "Pesanan {$pesanan->kode_pesanan} sedang dikerjakan oleh mekanik kami.",
            );

            return true;
        });

        if (! $berhasil) {
            return $this->tolakAksi('Status pesanan sudah berubah, pesanan tidak dapat mulai dikerjakan.');
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Pesanan ditandai sedang dikerjakan.',
        ]);
    }

    /**
     * Siap Dicek setelah tes mekanik. Form tes wajib agar mobil tidak diserahkan
     * tanpa pemeriksaan akhir.
     */
    public function selesai(Request $request, Pesanan $pesanan): JsonResponse
    {
        if ($pesanan->status !== Pesanan::STATUS_DIKERJAKAN) {
            return $this->tolakAksi(
                "Pesanan {$pesanan->kode_pesanan} belum mulai dikerjakan. "
                .'Tandai "Mulai Kerjakan" terlebih dahulu sebelum menyelesaikan.'
            );
        }

        // Pengaman: pesanan tidak boleh selesai tanpa tagihan; jasa atau sparepart saja cukup.
        $adaTagihan = $pesanan->detailLayanan()->disetujui()->exists()
            || $pesanan->detailSparepart()->disetujui()->exists();

        if (! $adaTagihan) {
            return $this->tolakAksi(
                "Pesanan {$pesanan->kode_pesanan} belum memiliki jasa maupun sparepart yang disetujui, "
                .'sehingga tagihannya kosong. Catat jasa atau sparepart yang dikerjakan terlebih dahulu.'
            );
        }

        $menunggu = $this->persetujuan->jumlahMenunggu($pesanan);

        if ($menunggu > 0) {
            return $this->tolakAksi(
                "Masih ada {$menunggu} jasa atau sparepart tambahan yang menunggu persetujuan pelanggan. "
                .'Tunggu keputusan pelanggan atau batalkan tambahan tersebut sebelum menyelesaikan pesanan.'
            );
        }

        $request->merge(['catatan' => ValidasiNama::rapikan($request->input('catatan'))]);
        $data = $request->validate([
            'id_mekanik' => [
                'required', 'integer',
                Rule::exists('tb_mekanik', 'id_mekanik')->where('aktif', true),
            ],
            'keluhan_teratasi' => ['accepted'],
            'uji_jalan' => ['accepted'],
            'cek_keselamatan' => ['accepted'],
            'catatan' => ['required', 'string', 'min:10', 'max:255', 'regex:'.ValidasiNama::POLA],
        ], [
            'id_mekanik.required' => 'Pilih mekanik penguji.',
            'id_mekanik.exists' => 'Mekanik penguji tidak ditemukan atau sudah nonaktif.',
            'keluhan_teratasi.accepted' => 'Centang bahwa keluhan awal sudah tidak muncul.',
            'uji_jalan.accepted' => 'Centang bahwa uji jalan sudah dilakukan.',
            'cek_keselamatan.accepted' => 'Centang pemeriksaan keselamatan.',
            'catatan.required' => 'Tulis catatan hasil tes.',
            'catatan.min' => 'Catatan minimal :min karakter.',
            'catatan.max' => 'Catatan maksimal :max karakter.',
            'catatan.regex' => 'Catatan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
        ]);

        $berhasil = DB::transaction(function () use ($request, $pesanan, $data) {
            $pesanan = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();
            if ($pesanan->status !== Pesanan::STATUS_DIKERJAKAN) {
                return false;
            }

            if ($pesanan->tesAkhirSemua()->where('putaran', $pesanan->servis_ulang)->exists()) {
                throw ValidationException::withMessages([
                    'catatan' => 'Tes putaran ini sudah tercatat. Muat ulang halaman.',
                ]);
            }

            $mekanik = Mekanik::findOrFail($data['id_mekanik']);

            $pesanan->tesAkhirSemua()->create([
                'id_mekanik' => $mekanik->id_mekanik,
                'putaran' => $pesanan->servis_ulang,
                'keluhan_teratasi' => true,
                'uji_jalan' => true,
                'cek_keselamatan' => true,
                'catatan' => $data['catatan'],
                'dicatat_oleh' => $request->user()->id_user,
                'waktu' => now(),
            ]);

            $pesanan->update([
                'status' => Pesanan::STATUS_SIAP_DICEK,
                'siap_dicek_at' => now(),
                'batas_ambil_at' => now()->addDays((int) config('app.batas_ambil_hari')),
            ]);
            $pesanan->forceFill([
                'hari_inap_awal_putaran' => $pesanan->hari_inap,
                'pengingat_ambil_1_at' => null,
                'pengingat_ambil_2_at' => null,
                'pengingat_biaya_inap_at' => null,
            ])->save();

            $pesanan->pengerjaan()
                ->whereNull('waktu_selesai')
                ->update(['waktu_selesai' => now()]);

            $pesanan->riwayatStatus()->create([
                'status' => Pesanan::STATUS_SIAP_DICEK,
                'jenis_peristiwa' => RiwayatStatus::PERISTIWA_TES_AKHIR,
                'keterangan' => "Dites mekanik {$mekanik->nama}. {$data['catatan']}",
                'diubah_oleh' => $request->user()->id_user,
                'waktu' => now(),
            ]);

            $this->bookingService->catatRiwayat(
                $pesanan,
                Pesanan::STATUS_SIAP_DICEK,
                $request->user()->id_user,
                'Pengerjaan selesai, kendaraan siap dicek.',
            );

            $this->kirimNotifikasi(
                $pesanan,
                'Mobil Siap Dicek',
                "Pesanan {$pesanan->kode_pesanan} siap dicoba.",
            );
            $this->kirimNotifikasi(
                $pesanan,
                'Mobil Sudah Dites',
                "Mobil sudah dites mekanik {$mekanik->nama}. Silakan coba mobil Anda. "
                ."Catatan: {$data['catatan']}",
            );

            return true;
        });

        if (! $berhasil) {
            return $this->tolakAksi('Status pesanan sudah berubah, pesanan tidak dapat ditandai siap dicek.');
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Pesanan siap dicek.',
        ]);
    }

    public function bukanGaransi(Request $request, Pesanan $pesanan, GaransiService $garansi): JsonResponse
    {
        $request->merge(['alasan' => ValidasiNama::rapikan($request->input('alasan'))]);
        $data = $request->validate([
            'alasan' => ['required', 'string', 'min:10', 'max:255', 'regex:'.ValidasiNama::POLA],
        ], [
            'alasan.required' => 'Tulis alasan pesanan ini bukan garansi.',
            'alasan.min' => 'Alasan minimal :min karakter.',
            'alasan.max' => 'Alasan maksimal :max karakter.',
            'alasan.regex' => 'Alasan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
        ]);

        $garansi->bukanGaransi($pesanan, $data['alasan'], $request->user()->id_user);

        return response()->json([
            'status' => 'success',
            'message' => "Pesanan {$pesanan->kode_pesanan} ditandai bukan garansi. "
                .'Jasa menunggu persetujuan pelanggan dengan harga normal.',
        ]);
    }

    public function berhenti(Request $request, Pesanan $pesanan, PemeriksaanService $pemeriksaan): JsonResponse
    {
        $request->merge(['alasan' => ValidasiNama::rapikan($request->input('alasan'))]);
        $data = $request->validate([
            'alasan' => ['required', 'string', 'min:10', 'max:255', 'regex:'.ValidasiNama::POLA],
        ], [
            'alasan.required' => 'Tulis alasan berhenti dan ambil mobil.',
            'alasan.min' => 'Alasan minimal :min karakter.',
            'alasan.max' => 'Alasan maksimal :max karakter.',
            'alasan.regex' => 'Alasan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
        ]);

        $pemeriksaan->berhenti($pesanan, $request->user()->id_user, $data['alasan']);

        return response()->json([
            'status' => 'success',
            'message' => 'Pesanan selesai dengan catatan.',
        ]);
    }

    /**
     * Validasi form terima. Perkiraan selesai dikirim sebagai datetime eksplisit
     * (`target_selesai_at`, format `Y-m-d\TH:i`, zona bisnis), paling lambat
     * 4 hari sejak pesanan mulai diproses. Payload durasi menit lama tetap
     * diterima supaya klien lama tidak patah.
     *
     * @return array{id_mekanik:int, id_mekanik_pembantu:array<int, int>, target_selesai_at:Carbon|null, durasi_target_menit:int|null, red_threshold_minutes:int|null}
     */
    private function validasiTerima(Request $request, Pesanan $pesanan): array
    {
        $mekanikAktif = Rule::exists('tb_mekanik', 'id_mekanik')->where('aktif', true);
        $data = $request->validate([
            'id_mekanik' => ['required', 'integer', $mekanikAktif],
            'id_mekanik_pembantu' => ['nullable', 'array', 'max:'.(Pengerjaan::MEKANIK_PER_MOBIL_MAKS - 1)],
            'id_mekanik_pembantu.*' => ['integer', 'distinct', 'different:id_mekanik', $mekanikAktif],
            'target_selesai_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            // Jalur lama (durasi menit): plafon DURASI_MAKS berlaku bila tidak ada tanggal.
            'durasi_target_menit' => ['nullable', 'integer', 'min:1', 'max:'.DeadlineService::DURASI_MAKS],
            'red_threshold_minutes' => ['nullable', 'integer', 'min:1', 'max:'.DeadlineService::THRESHOLD_MAKS],
        ], [
            'id_mekanik.required' => 'Harap pilih mekanik penanggung jawab terlebih dahulu.',
            'id_mekanik.exists' => 'Mekanik yang dipilih tidak ditemukan atau sudah tidak aktif.',
            'id_mekanik_pembantu.max' => 'Satu mobil maksimal dikerjakan '.Pengerjaan::MEKANIK_PER_MOBIL_MAKS.' mekanik (1 penanggung jawab dan 2 pembantu).',
            'id_mekanik_pembantu.*.distinct' => 'Mekanik pembantu tidak boleh dipilih dua kali.',
            'id_mekanik_pembantu.*.different' => 'Mekanik pembantu tidak boleh sama dengan penanggung jawab.',
            'id_mekanik_pembantu.*.exists' => 'Mekanik pembantu tidak ditemukan atau sudah tidak aktif.',
            'target_selesai_at.date_format' => 'Perkiraan selesai harus berformat YYYY-MM-DDTHH:MM.',
            'durasi_target_menit.integer' => 'Perkiraan selesai harus berupa angka menit.',
            'durasi_target_menit.min' => 'Perkiraan selesai minimal 1 menit.',
            'durasi_target_menit.max' => 'Perkiraan selesai maksimal '.DeadlineService::DURASI_MAKS.' menit.',
            'red_threshold_minutes.integer' => 'Ambang merah harus berupa angka menit.',
            'red_threshold_minutes.min' => 'Ambang merah minimal 1 menit.',
            'red_threshold_minutes.max' => 'Ambang merah maksimal :max menit.',
        ]);

        $durasi = isset($data['durasi_target_menit']) ? (int) $data['durasi_target_menit'] : null;
        $ambang = isset($data['red_threshold_minutes']) ? (int) $data['red_threshold_minutes'] : null;
        $waktu = $data['target_selesai_at'] ?? null;

        $target = null;

        if ($waktu !== null && $waktu !== '') {
            // datetime-local tanpa offset: ditafsirkan dalam zona bisnis.
            $target = WaktuBisnis::parseWebDateTime($waktu);
            $this->periksaTargetTerima($pesanan, $target);
            $this->periksaAmbangTerhadapTarget($this->dasarProses($pesanan), $target, $ambang);
        } else {
            $this->periksaBatasDeadline($pesanan, $durasi, $ambang);
        }

        return [
            'id_mekanik' => (int) $data['id_mekanik'],
            'id_mekanik_pembantu' => array_map('intval', $data['id_mekanik_pembantu'] ?? []),
            'target_selesai_at' => $target,
            'durasi_target_menit' => $durasi,
            'red_threshold_minutes' => $ambang,
        ];
    }

    /**
     * Perkiraan selesai harus setelah mobil datang dan paling lambat 4 hari
     * sejak pesanan mulai diproses (jam kedatangan slot, atau saat diterima).
     */
    private function periksaTargetTerima(Pesanan $pesanan, Carbon $target): void
    {
        if ($target->lessThanOrEqualTo(WaktuBisnis::sekarang())) {
            throw ValidationException::withMessages([
                'target_selesai_at' => 'Perkiraan selesai harus setelah waktu sekarang.',
            ]);
        }

        $dasar = $this->dasarProses($pesanan);

        if ($target->lessThanOrEqualTo($dasar)) {
            throw ValidationException::withMessages([
                'target_selesai_at' => 'Perkiraan selesai harus setelah jam kedatangan mobil.',
            ]);
        }

        $batas = $dasar->copy()->addDays(DeadlineService::TERIMA_MAKS_HARI);

        if ($target->greaterThan($batas)) {
            throw ValidationException::withMessages([
                'target_selesai_at' => 'Perkiraan selesai maksimal '.DeadlineService::TERIMA_MAKS_HARI
                    .' hari sejak pesanan mulai diproses.',
            ]);
        }
    }

    /**
     * Titik mulai hitung batas: jam kedatangan slot bila mobil datang nanti,
     * atau saat ini; satu aturan dengan perhitungan deadline.
     */
    private function dasarProses(Pesanan $pesanan): Carbon
    {
        $sekarang = WaktuBisnis::sekarang();
        $mulaiSlot = $pesanan->waktuMulaiSlot();

        return $mulaiSlot !== null && $mulaiSlot->isAfter($sekarang) ? $mulaiSlot : $sekarang;
    }

    /**
     * Ambang merah tidak boleh melebihi sisa waktu sampai perkiraan selesai
     * (kalau tidak, warning menyala sejak awal).
     */
    private function periksaAmbangTerhadapTarget(Carbon $dasar, Carbon $target, ?int $ambang): void
    {
        if ($ambang === null) {
            return;
        }

        $sisa = (int) $dasar->diffInMinutes($target);

        if ($ambang > $sisa) {
            throw ValidationException::withMessages([
                'red_threshold_minutes' => "Ambang merah maksimal {$sisa} menit, tidak boleh melebihi perkiraan selesai.",
            ]);
        }
    }

    /**
     * Durasi tidak boleh melebihi saran estimasi layanan, dan ambang merah
     * tidak boleh melebihi durasi (kalau tidak, warning menyala sejak awal).
     */
    private function periksaBatasDeadline(Pesanan $pesanan, ?int $durasi, ?int $ambang): void
    {
        if ($durasi === null || $durasi < 1) {
            return;
        }

        $saran = $pesanan->totalEstimasiMenit();

        if ($saran > 0 && $durasi > $saran) {
            throw ValidationException::withMessages([
                'durasi_target_menit' => "Perkiraan selesai maksimal {$saran} menit sesuai estimasi layanan.",
            ]);
        }

        if ($ambang !== null && $ambang > $durasi) {
            throw ValidationException::withMessages([
                'red_threshold_minutes' => "Ambang merah maksimal {$durasi} menit, tidak boleh melebihi perkiraan selesai.",
            ]);
        }
    }

    /** Kembalikan kuota slot bila pesanan memakai slot; terisi tak boleh negatif. */
    private function kembalikanKuota(Pesanan $pesanan): void
    {
        if ($pesanan->id_slot === null) {
            return;
        }

        $slot = $pesanan->slot()->lockForUpdate()->first();

        if ($slot !== null && $slot->terisi > 0) {
            $slot->decrement('terisi');
        }
    }

    private function kirimNotifikasi(Pesanan $pesanan, string $judul, string $pesan): void
    {
        $pesanan->notifikasi()->create([
            'judul' => $judul,
            'pesan' => $pesan,
            'waktu_kirim' => now(),
            'dibaca' => false,
        ]);
    }

    private function tolakAksi(string $pesan): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $pesan], 422);
    }
}
