<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CatatPembayaranRequest;
use App\Http\Requests\Admin\CatatSparepartRequest;
use App\Http\Requests\Admin\RescheduleDeadlineRequest;
use App\Http\Requests\Admin\StorePesananRequest;
use App\Http\Requests\Admin\TerimaPesananRequest;
use App\Http\Requests\Admin\TolakPesananRequest;
use App\Http\Requests\Admin\UpdatePesananRequest;
use App\Models\DetailSparepart;
use App\Models\JenisLayanan;
use App\Models\Mekanik;
use App\Models\MetodeBayar;
use App\Models\Mobil;
use App\Models\Notifikasi;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\Sparepart;
use App\Services\BookingService;
use App\Services\DeadlineService;
use App\Services\SparepartService;
use App\Support\WaktuBisnis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Pengelolaan pesanan oleh admin: verifikasi, penugasan mekanik,
 * penolakan, dan penyelesaian.
 *
 * Setiap perubahan status menulis tb_riwayat_status (jejak audit) dan
 * tb_notifikasi (agar pelanggan melihatnya di aplikasi mobile) — memakai
 * BookingService agar formatnya identik dengan yang ditulis sisi mobile.
 */
class PesananController extends Controller
{
    public function __construct(
        private BookingService $bookingService,
        private SparepartService $sparepartService,
        private DeadlineService $deadlineService,
    ) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $pencarian = mb_substr(trim((string) $request->query('q')), 0, 100);
        $lewatDeadline = $request->boolean('overdue');

        $daftarStatus = [
            Pesanan::STATUS_MENUNGGU, Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DITOLAK,
            Pesanan::STATUS_DIKERJAKAN, Pesanan::STATUS_SELESAI, Pesanan::STATUS_DIBATALKAN,
        ];
        if ($status !== null && ! in_array($status, $daftarStatus, true)) {
            abort(422, 'Status tidak dikenali.');
        }

        $pesanan = Pesanan::with(['pelanggan', 'mobil', 'slot'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($pencarian, function ($q) use ($pencarian) {
                $q->where(function ($sub) use ($pencarian) {
                    $sub->where('kode_pesanan', 'like', "%{$pencarian}%")
                        ->orWhereHas('pelanggan', fn ($p) => $p->where('nama', 'like', "%{$pencarian}%"))
                        ->orWhereHas('mobil', fn ($m) => $m->where('plat_nomor', 'like', "%{$pencarian}%"));
                });
            })
            // Filter "Lewat Deadline" (PRD § 4.4): hanya pesanan non-terminal
            // yang targetnya sudah lewat — konsisten dengan daftar overdue API.
            ->when($lewatDeadline, function ($q) {
                $q->whereNotNull('target_selesai_at')
                    ->whereNotIn('status', [
                        Pesanan::STATUS_SELESAI,
                        Pesanan::STATUS_DITOLAK,
                        Pesanan::STATUS_DIBATALKAN,
                    ])
                    ->where('target_selesai_at', '<', now());
            })
            // Overdue paling mendesak ditampilkan paling atas.
            ->when($lewatDeadline, fn ($q) => $q->orderBy('target_selesai_at'))
            ->when(! $lewatDeadline, fn ($q) => $q->orderByDesc('waktu_pesan'))
            ->paginate(15)
            ->withQueryString();

        return view('pesanan.index', [
            'pesanan' => $pesanan,
            'status' => $status,
            'pencarian' => $pencarian,
            'lewatDeadline' => $lewatDeadline,
            'jumlahPerStatus' => $this->jumlahPerStatus(),
            'jumlahOverdue' => $this->jumlahOverdue(),
            // Dibutuhkan modal Proses Pesanan (Terima/Tolak) di halaman daftar.
            'daftarMekanik' => Mekanik::where('aktif', true)->orderBy('nama')->get(),
        ]);
    }

    public function show(Pesanan $pesanan): View
    {
        $pesanan->load([
            'pelanggan.user', 'mobil', 'slot', 'detailLayanan.layanan',
            'detailSparepart.sparepart', 'pengerjaan.mekanik',
            'keluhanTambahan', 'riwayatStatus.diubahOleh', 'pembayaran.metode',
        ]);

        return view('pesanan.show', [
            'pesanan' => $pesanan,
            'daftarMekanik' => Mekanik::where('aktif', true)->orderBy('nama')->get(),
            'daftarSparepart' => Sparepart::where('stok', '>', 0)->orderBy('nama')->get(),
            'bolehUbahRincian' => in_array($pesanan->status, Pesanan::STATUS_BOLEH_RINCIAN, true)
                && Gate::allows('kelola-panel'),
            'bolehCatatBayar' => $pesanan->status === Pesanan::STATUS_SELESAI
                && ! $pesanan->pembayaran?->sudahLunas()
                && Gate::allows('kelola-panel'),
            'daftarMetodeBayar' => MetodeBayar::where('aktif', true)->orderBy('nama_metode')->get(),
        ]);
    }

    /**
     * Form pesanan baru atas nama pelanggan terdaftar (telepon / walk-in).
     * Pelanggan sendiri hanya dibuat lewat aplikasi mobile.
     */
    public function create(): View
    {
        return view('pesanan.create', $this->dataForm());
    }

    public function store(StorePesananRequest $request): JsonResponse
    {
        $data = $request->validated();

        $pesanan = $this->bookingService->buatPesananAdmin(
            Pelanggan::findOrFail($data['id_pelanggan']),
            $data,
            $request->user()->id_user,
        );

        return response()->json([
            'status' => 'success',
            'message' => "Pesanan {$pesanan->kode_pesanan} berhasil dibuat dan menunggu diproses.",
            'redirect' => route('admin.pesanan.show', $pesanan),
        ], 201);
    }

    public function edit(Pesanan $pesanan): View|RedirectResponse
    {
        if (! $pesanan->dapatDiubah()) {
            return redirect()->route('admin.pesanan.show', $pesanan);
        }

        $pesanan->load(['pelanggan.mobil', 'slot', 'detailLayanan']);

        return view('pesanan.edit', [
            'pesanan' => $pesanan,
            ...$this->dataForm($pesanan),
        ]);
    }

    public function update(UpdatePesananRequest $request, Pesanan $pesanan): JsonResponse
    {
        $pesanan = $this->bookingService->ubahPesanan($pesanan, $request->validated(), $request->user()->id_user);

        return response()->json([
            'status' => 'success',
            'message' => "Pesanan {$pesanan->kode_pesanan} berhasil diperbarui.",
            'redirect' => route('admin.pesanan.show', $pesanan),
        ]);
    }

    public function destroy(Pesanan $pesanan): JsonResponse
    {
        $kode = $this->bookingService->hapusPesanan($pesanan);

        return response()->json([
            'status' => 'success',
            'message' => "Pesanan {$kode} berhasil dihapus.",
            'redirect' => route('admin.pesanan.index'),
        ]);
    }

    /**
     * Catat pemakaian sparepart pada pesanan — stok berkurang di sini.
     */
    public function catatSparepart(CatatSparepartRequest $request, Pesanan $pesanan): JsonResponse
    {
        if (! in_array($pesanan->status, Pesanan::STATUS_BOLEH_RINCIAN, true)) {
            return $this->tolakAksi(
                'Rincian hanya dapat diubah saat pesanan menunggu, diterima, atau dikerjakan. '
                ."Pesanan {$pesanan->kode_pesanan} berstatus {$pesanan->status}."
            );
        }

        $detail = $this->sparepartService->catatPemakaian(
            $pesanan,
            (int) $request->validated('id_sparepart'),
            (int) $request->validated('jumlah'),
        );
        $sparepart = $detail->sparepart;

        return response()->json([
            'status' => 'success',
            'message' => $detail->menungguPersetujuan()
                ? "{$sparepart->nama} dicatat dan menunggu persetujuan pelanggan. Stok berkurang setelah disetujui."
                : "Pemakaian {$sparepart->nama} berhasil dicatat. Stok tersisa {$sparepart->fresh()->stok} {$sparepart->satuan}.",
        ]);
    }

    /**
     * Batalkan pemakaian sparepart, stok dikembalikan bila sudah sempat berkurang.
     */
    public function hapusSparepart(Request $request, Pesanan $pesanan, int $detail): JsonResponse
    {
        if (! in_array($pesanan->status, Pesanan::STATUS_BOLEH_RINCIAN, true)) {
            return $this->tolakAksi(
                'Rincian hanya dapat diubah saat pesanan menunggu, diterima, atau dikerjakan. '
                ."Pesanan {$pesanan->kode_pesanan} berstatus {$pesanan->status}."
            );
        }

        $stokKembali = $this->sparepartService->hapusPemakaian($pesanan, $detail);

        return response()->json([
            'status' => 'success',
            'message' => $stokKembali
                ? 'Pemakaian sparepart dibatalkan dan stok dikembalikan ke persediaan.'
                : 'Sparepart tambahan dibatalkan.',
        ]);
    }

    /**
     * Catat pembayaran lunas sebesar total biaya untuk pesanan yang sudah selesai.
     */
    public function catatPembayaran(CatatPembayaranRequest $request, Pesanan $pesanan): JsonResponse
    {
        if ($pesanan->status !== Pesanan::STATUS_SELESAI) {
            return $this->tolakAksi(
                "Pembayaran hanya dapat dicatat setelah pesanan selesai. Pesanan {$pesanan->kode_pesanan} berstatus {$pesanan->status}."
            );
        }

        $sudahLunas = DB::transaction(function () use ($request, $pesanan) {
            $pembayaran = $pesanan->pembayaran()->lockForUpdate()->first();

            if ($pembayaran?->sudahLunas()) {
                return true;
            }

            $pesanan->pembayaran()->updateOrCreate([], [
                'id_metode' => $request->validated('id_metode'),
                'jumlah' => $pesanan->total_biaya,
                'status_bayar' => Pembayaran::STATUS_LUNAS,
                'waktu_bayar' => now(),
                'diverifikasi_oleh' => $request->user()->id_user,
                'catatan' => $request->validated('catatan') ?: null,
            ]);

            $pesanan->notifikasi()->create([
                'judul' => 'Pembayaran Diterima',
                'jenis' => Notifikasi::JENIS_PEMBAYARAN_LUNAS,
                'pesan' => "Pembayaran pesanan {$pesanan->kode_pesanan} sebesar Rp "
                    .number_format((float) $pesanan->total_biaya, 0, ',', '.').' sudah lunas. Terima kasih.',
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return false;
        });

        if ($sudahLunas) {
            return $this->tolakAksi("Pesanan {$pesanan->kode_pesanan} sudah lunas.");
        }

        return response()->json([
            'status' => 'success',
            'message' => "Pembayaran pesanan {$pesanan->kode_pesanan} dicatat lunas.",
        ]);
    }

    /**
     * Terima pesanan + tugaskan mekanik.
     */
    public function terima(TerimaPesananRequest $request, Pesanan $pesanan): JsonResponse
    {
        if ($pesanan->status !== Pesanan::STATUS_MENUNGGU) {
            return $this->tolakAksi(
                "Pesanan {$pesanan->kode_pesanan} sudah berstatus {$pesanan->status} dan tidak dapat diterima lagi."
            );
        }

        if ($pesanan->slotSudahBerakhir()) {
            return $this->tolakAksi(
                "Jadwal servis pesanan {$pesanan->kode_pesanan} sudah berakhir. "
                .'Gunakan Tolak, lalu minta pelanggan membuat pesanan baru.'
            );
        }

        DB::transaction(function () use ($request, $pesanan) {
            $pesanan->update(['status' => Pesanan::STATUS_DITERIMA]);

            // Penugasan mekanik dicatat atas nama admin yang login
            // (mekanik tidak punya akun — konsep_rancanganBasisData.md).
            $pesanan->pengerjaan()->create([
                'id_mekanik' => $request->validated('id_mekanik'),
                'dicatat_oleh' => $request->user()->id_user,
            ]);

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

            // Deadline ditetapkan saat pesanan diterima (keputusan PO no.1).
            // Form mengirim DURASI menit; target dihitung dari waktu bisnis
            // sekarang agar tanpa komponen tanggal — bengkel tidak menetapkan
            // selesai di tanggal lain. Bersifat opsional: bila admin
            // mengosongkan, pesanan tetap diterima dan mengembalikan
            // `deadline: null` ke mobile.
            $durasi = $request->validated('durasi_target_menit');

            if ($durasi !== null) {
                $this->deadlineService->setDeadline(
                    pesanan: $pesanan,
                    target: WaktuBisnis::sekarang()->addMinutes((int) $durasi)->utc(),
                    threshold: $request->validated('red_threshold_minutes'),
                    idUser: $request->user()->id_user,
                );
            }
        });

        return response()->json([
            'status' => 'success',
            'message' => $request->validated('durasi_target_menit') !== null
                ? 'Pesanan berhasil diterima, mekanik ditugaskan, dan deadline servis ditetapkan.'
                : 'Pesanan berhasil diterima dan mekanik telah ditugaskan.',
        ]);
    }

    /**
     * Jadwalkan ulang deadline servis (PRD § 7.4).
     *
     * Endpoint web untuk admin — sisi mobile tidak mengubah deadline.
     * Notifikasi penundaan ke pelanggan ditangani DeadlineService agar
     * dedupe-nya konsisten dengan notifikasi API.
     */
    public function rescheduleDeadline(RescheduleDeadlineRequest $request, Pesanan $pesanan): JsonResponse
    {
        $jadwal = $this->deadlineService->reschedule(
            pesanan: $pesanan,
            target: WaktuBisnis::parseWebDateTime($request->validated('target_selesai_at')),
            threshold: $request->validated('red_threshold_minutes') ?? DeadlineService::THRESHOLD_DEFAULT,
            alasan: $request->validated('alasan'),
            expectedVersi: (int) $request->validated('expected_deadline_version'),
            idUser: $request->user()->id_user,
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Deadline servis dijadwalkan ulang menjadi '
                .WaktuBisnis::tampil($jadwal->target_selesai_at)->translatedFormat('d M Y, H:i').'.',
        ]);
    }

    /**
     * Tolak pesanan + kembalikan kuota slotnya.
     */
    public function tolak(TolakPesananRequest $request, Pesanan $pesanan): JsonResponse
    {
        if ($pesanan->status !== Pesanan::STATUS_MENUNGGU) {
            return $this->tolakAksi(
                "Pesanan {$pesanan->kode_pesanan} sudah berstatus {$pesanan->status} dan tidak dapat ditolak."
            );
        }

        $keterangan = $request->validated('keterangan');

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

    /**
     * Tandai pesanan selesai dikerjakan.
     */
    /**
     * Tandai pesanan mulai dikerjakan mekanik.
     *
     * Ini tahap antara setelah pesanan diterima: admin mencatat laporan lisan
     * mekanik bahwa pengerjaan benar-benar dimulai, sehingga waktu_mulai
     * terisi dan pelanggan melihat progres di aplikasi mobile.
     */
    public function kerjakan(Request $request, Pesanan $pesanan): JsonResponse
    {
        if ($pesanan->status !== Pesanan::STATUS_DITERIMA) {
            return $this->tolakAksi(
                "Pesanan {$pesanan->kode_pesanan} sudah berstatus {$pesanan->status}. "
                .'Hanya pesanan yang baru diterima yang dapat mulai dikerjakan.'
            );
        }

        if (! $pesanan->detailLayanan()->exists()) {
            return $this->tolakAksi(
                "Pesanan {$pesanan->kode_pesanan} belum memiliki layanan servis. "
                .'Tetapkan layanan lewat Ubah Pesanan setelah mobil diperiksa, lalu mulai kerjakan.'
            );
        }

        $mekanik = $pesanan->pengerjaan()->latest('id_pengerjaan')->first()?->mekanik;
        $bentrok = $mekanik?->pesananDikerjakanSelain($pesanan);

        if ($bentrok !== null) {
            return $this->tolakAksi(
                "Mekanik {$mekanik->nama} masih mengerjakan pesanan {$bentrok->kode_pesanan}. "
                .'Selesaikan pesanan itu dulu atau tugaskan mekanik lain.'
            );
        }

        DB::transaction(function () use ($request, $pesanan) {
            $pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);

            // Catat kapan pengerjaan dimulai pada penugasan yang berjalan.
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
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Pesanan ditandai sedang dikerjakan.',
        ]);
    }

    /**
     * Selesaikan pengerjaan.
     *
     * Hanya dari status `dikerjakan` — alur wajib berurutan:
     * diterima → dikerjakan → selesai.
     */
    public function selesai(Request $request, Pesanan $pesanan): JsonResponse
    {
        if ($pesanan->status !== Pesanan::STATUS_DIKERJAKAN) {
            return $this->tolakAksi(
                "Pesanan {$pesanan->kode_pesanan} belum mulai dikerjakan. "
                .'Tandai "Mulai Kerjakan" terlebih dahulu sebelum menyelesaikan.'
            );
        }

        // Pengaman: pesanan tidak boleh selesai tanpa tagihan jasa sama sekali.
        if (! $pesanan->detailLayanan()->exists()) {
            return $this->tolakAksi(
                "Pesanan {$pesanan->kode_pesanan} belum memiliki layanan servis sehingga tagihannya kosong."
            );
        }

        $menunggu = $pesanan->detailSparepart()
            ->where('status_persetujuan', DetailSparepart::PERSETUJUAN_MENUNGGU)
            ->count();

        if ($menunggu > 0) {
            return $this->tolakAksi(
                "Masih ada {$menunggu} sparepart tambahan yang menunggu persetujuan pelanggan. "
                .'Tunggu keputusan pelanggan atau batalkan sparepart tersebut sebelum menyelesaikan pesanan.'
            );
        }

        DB::transaction(function () use ($request, $pesanan) {
            $pesanan->update(['status' => Pesanan::STATUS_SELESAI]);

            // Tutup penugasan yang masih berjalan.
            $pesanan->pengerjaan()
                ->whereNull('waktu_selesai')
                ->update(['waktu_selesai' => now()]);

            $this->bookingService->catatRiwayat(
                $pesanan,
                Pesanan::STATUS_SELESAI,
                $request->user()->id_user,
                'Pengerjaan selesai, kendaraan siap diambil.',
            );

            $this->kirimNotifikasi(
                $pesanan,
                'Servis Selesai',
                "Pesanan {$pesanan->kode_pesanan} telah selesai dikerjakan. Silakan cek nota pembayaran.",
            );
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Pesanan ditandai selesai.',
        ]);
    }

    /**
     * Kembalikan kuota slot bila pesanan memakai slot.
     *
     * Dikunci dan dijaga agar terisi tidak pernah negatif, sama seperti
     * logika pembatalan dari sisi mobile.
     */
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

    /**
     * Pilihan untuk form buat/ubah pesanan.
     *
     * Slot hanya yang lolos gate, ditambah slot pesanan ini sendiri agar
     * pilihan lamanya tetap tampil walaupun sudah penuh atau lewat.
     *
     * @return array{daftarPelanggan: Collection<int, array{id:int, nama:string, no_hp:string, mobil:array<int, array{id:int, label:string}>}>, daftarLayanan: \Illuminate\Database\Eloquent\Collection<int, JenisLayanan>, daftarSlot: \Illuminate\Database\Eloquent\Collection<int, SlotJadwal>}
     */
    private function dataForm(?Pesanan $pesanan = null): array
    {
        $pelanggan = $pesanan !== null
            ? collect([$pesanan->pelanggan])
            : Pelanggan::with('mobil')->orderBy('nama')->get();

        return [
            'daftarPelanggan' => $pelanggan->map(fn (Pelanggan $p) => [
                'id' => $p->id_pelanggan,
                'nama' => $p->nama,
                'no_hp' => $p->no_hp,
                'mobil' => $p->mobil->map(fn (Mobil $m) => [
                    'id' => $m->id_mobil,
                    'label' => trim("{$m->plat_nomor} · {$m->merk} {$m->tipe}"),
                ])->values()->all(),
            ])->values(),
            'daftarLayanan' => JenisLayanan::where('aktif', true)->orderBy('nama_layanan')->get(),
            'daftarSlot' => SlotJadwal::where(fn ($q) => $q->tersedia())
                ->when($pesanan?->id_slot, fn ($q, $idSlot) => $q->orWhere('id_slot', $idSlot))
                ->urut()
                ->get(),
        ];
    }

    private function tolakAksi(string $pesan): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $pesan], 422);
    }

    /**
     * Jumlah pesanan per status, untuk badge di sidebar/daftar.
     *
     * @return array<string, int>
     */
    private function jumlahPerStatus(): array
    {
        $hitungan = Pesanan::selectRaw('status, count(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status')
            ->all();

        $lengkap = [];
        foreach ([
            Pesanan::STATUS_MENUNGGU,
            Pesanan::STATUS_DITERIMA,
            Pesanan::STATUS_DIKERJAKAN,
            Pesanan::STATUS_SELESAI,
            Pesanan::STATUS_DITOLAK,
            Pesanan::STATUS_DIBATALKAN,
        ] as $status) {
            $lengkap[$status] = (int) ($hitungan[$status] ?? 0);
        }

        return $lengkap;
    }

    /**
     * Jumlah pesanan non-terminal yang sudah melewati deadline-nya.
     *
     * Definisi identik dengan filter `?overdue=1` dan endpoint API
     * `GET /api/v1/admin/pesanan/overdue` (PRD § 7.5).
     */
    private function jumlahOverdue(): int
    {
        return Pesanan::whereNotNull('target_selesai_at')
            ->whereNotIn('status', [
                Pesanan::STATUS_SELESAI,
                Pesanan::STATUS_DITOLAK,
                Pesanan::STATUS_DIBATALKAN,
            ])
            ->where('target_selesai_at', '<', now())
            ->count();
    }
}
