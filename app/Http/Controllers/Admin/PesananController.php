<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JenisLayanan;
use App\Models\Mekanik;
use App\Models\MetodeBayar;
use App\Models\Mobil;
use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\Sparepart;
use App\Services\BookingService;
use App\Services\PenugasanMekanikService;
use App\Services\SparepartService;
use App\Support\ValidasiNama;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * CRUD pesanan dari panel admin (buat, ubah, hapus, rincian sparepart).
 * Perubahan status ditangani PesananStatusController.
 */
class PesananController extends Controller
{
    public function __construct(
        private BookingService $bookingService,
        private SparepartService $sparepartService,
    ) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $pencarian = mb_substr(trim((string) $request->query('q')), 0, 100);
        $lewatDeadline = $request->boolean('overdue');

        $daftarStatus = [
            Pesanan::STATUS_MENUNGGU, Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DITOLAK,
            Pesanan::STATUS_DIKERJAKAN, Pesanan::STATUS_SIAP_DICEK, Pesanan::STATUS_SELESAI, Pesanan::STATUS_DIBATALKAN,
        ];
        if ($status !== null && ! in_array($status, $daftarStatus, true)) {
            abort(422, 'Status tidak dikenali.');
        }

        $pesanan = Pesanan::with(['pelanggan', 'mobil', 'slot', 'pesananAsal'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($pencarian, fn ($q) => $q->cari($pencarian))
            ->when($request->integer('servis_ulang') >= 2, fn ($q) => $q->where('servis_ulang', '>=', 2))
            // "Lewat Deadline": hanya pesanan non-terminal yang targetnya sudah lewat.
            ->when($lewatDeadline, function ($q) {
                $q->whereNotNull('target_selesai_at')
                    ->whereNotIn('status', [
                        Pesanan::STATUS_SELESAI,
                        Pesanan::STATUS_DITOLAK,
                        Pesanan::STATUS_DIBATALKAN,
                    ])
                    ->where('target_selesai_at', '<', now());
            })
            ->when($lewatDeadline, fn ($q) => $q->orderBy('target_selesai_at'))
            ->when(! $lewatDeadline, fn ($q) => $q->orderByDesc('waktu_pesan'))
            ->paginate(15)
            ->withQueryString();

        return view('pesanan.index', [
            'pesanan' => $pesanan,
            'status' => $status,
            'pencarian' => $pencarian,
            'lewatDeadline' => $lewatDeadline,
            'jumlahPerStatus' => Pesanan::jumlahPerStatus(),
            'jumlahOverdue' => $this->jumlahOverdue(),
            'daftarMekanik' => Mekanik::with('keahlian')->where('aktif', true)->orderBy('nama')->get(),
        ]);
    }

    public function show(Pesanan $pesanan): View
    {
        $pesanan->load([
            'pelanggan.user', 'mobil', 'slot', 'detailLayanan.layanan',
            'detailSparepart.sparepart', 'pengerjaan.mekanik.keahlian',
            'riwayatStatus.diubahOleh', 'pembayaran.metode', 'tesAkhir.mekanik',
        ]);

        $bolehTinjau = Gate::allows('kelola-panel')
            && (($pesanan->status === Pesanan::STATUS_SIAP_DICEK && $pesanan->servis_ulang >= 1)
                || ($pesanan->status === Pesanan::STATUS_SELESAI
                    && $pesanan->selesai_dengan_catatan
                    && ! $pesanan->pembayaran?->sudahLunas()));

        return view('pesanan.show', [
            'pesanan' => $pesanan,
            'daftarMekanik' => Mekanik::with('keahlian')->where('aktif', true)->orderBy('nama')->get(),
            'mekanikTidakTersedia' => app(PenugasanMekanikService::class)->tidakTersediaUntuk($pesanan),
            'daftarSparepart' => Sparepart::where('stok', '>', 0)->orderBy('nama')->get(),
            'daftarLayanan' => JenisLayanan::where('aktif', true)->orderBy('nama_layanan')->get(),
            'bolehUbahRincian' => in_array($pesanan->status, Pesanan::STATUS_BOLEH_RINCIAN, true)
                && Gate::allows('kelola-panel'),
            'bolehCatatBayar' => $pesanan->status === Pesanan::STATUS_SELESAI
                && ! $pesanan->pembayaran?->sudahLunas()
                && ! ($pesanan->id_pesanan_asal !== null && (float) $pesanan->total_biaya === 0.0)
                && Gate::allows('kelola-panel'),
            'bolehUbahTim' => in_array($pesanan->status, [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN], true)
                && Gate::allows('kelola-panel'),
            'daftarMetodeBayar' => MetodeBayar::where('aktif', true)->manual()->orderBy('nama_metode')->get(),
            'bolehTinjauTagihan' => $bolehTinjau,
        ]);
    }

    /** Daftar mekanik yang tidak bisa dipilih untuk pesanan ini, untuk modal Proses Pesanan. */
    public function mekanikTidakTersedia(Pesanan $pesanan): JsonResponse
    {
        $hasil = app(PenugasanMekanikService::class)->tidakTersediaUntuk($pesanan);

        return response()->json([
            'status' => 'success',
            'data' => collect($hasil)
                ->map(fn (string $alasan, int $id): array => ['id_mekanik' => $id, 'alasan' => $alasan])
                ->values(),
        ]);
    }

    /** Form pesanan baru atas nama pelanggan terdaftar (telepon / walk-in). */
    public function create(Request $request): View
    {
        $asalGaransi = $request->filled('garansi') ? Pesanan::findOrFail($request->integer('garansi')) : null;
        abort_if($asalGaransi !== null && ! $asalGaransi->dapatAjukanGaransi(), 422, 'Garansi tidak berlaku.');

        return view('pesanan.create', [...$this->dataForm($asalGaransi), 'asalGaransi' => $asalGaransi]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge($this->rapikanRincian($request));

        $data = $request->validate(
            [
                'id_pelanggan' => ['required', 'integer', 'min:1', Rule::exists('tb_pelanggan', 'id_pelanggan')],
                'id_pesanan_asal' => ['nullable', 'integer', Rule::exists('tb_pesanan', 'id_pesanan')],
                ...$this->aturanRincian(),
            ],
            $this->pesanValidasi(),
        );

        $asal = isset($data['id_pesanan_asal']) ? Pesanan::findOrFail($data['id_pesanan_asal']) : null;
        if ($asal !== null) {
            $request->validate(['id_slot' => ['required', 'integer', Rule::exists('tb_slot_jadwal', 'id_slot')]]);
            $pesanan = $this->bookingService->buatPesanan(Pelanggan::findOrFail($data['id_pelanggan']), $data, $asal, $request->user()->id_user);
        } else {
            $pesanan = $this->bookingService->buatPesananAdmin(
                Pelanggan::findOrFail($data['id_pelanggan']),
                $data,
                $request->user()->id_user,
            );
        }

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

    public function update(Request $request, Pesanan $pesanan): JsonResponse
    {
        $request->merge($this->rapikanRincian($request));

        $data = $request->validate($this->aturanRincian(), $this->pesanValidasi());

        $pesanan = $this->bookingService->ubahPesanan($pesanan, $data, $request->user()->id_user);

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

    /** Catat sparepart; saat pesanan dikerjakan, menunggu persetujuan pelanggan dulu. */
    public function catatSparepart(Request $request, Pesanan $pesanan): JsonResponse
    {
        if (! in_array($pesanan->status, Pesanan::STATUS_BOLEH_RINCIAN, true)) {
            return $this->tolakAksi($this->pesanRincianTerkunci($pesanan));
        }

        if ($pesanan->menungguKedatangan()) {
            return $this->tolakAksi('Catat kedatangan mobil dulu sebelum mencatat estimasi.');
        }

        // Saat dikerjakan sparepart menunggu persetujuan pelanggan, jadi alasannya wajib.
        $alasan = ValidasiNama::rapikan($request->input('alasan'));
        $request->merge([
            'alasan' => $alasan === '' ? null : $alasan,
            'alasan_ditanggung' => ValidasiNama::rapikan($request->input('alasan_ditanggung')) ?: null,
        ]);
        $perluAlasan = $pesanan->status === Pesanan::STATUS_DIKERJAKAN;
        $ditanggung = $request->boolean('ditanggung_bengkel');

        $data = $request->validate([
            'id_sparepart' => ['required', 'integer', 'exists:tb_sparepart,id_sparepart'],
            'jumlah' => ['required', 'integer', 'min:1', 'max:'.Sparepart::JUMLAH_PAKAI_MAKS],
            'alasan' => [$perluAlasan && ! $ditanggung ? 'required' : 'nullable', 'string', 'min:10', 'max:255', 'regex:'.ValidasiNama::POLA],
            'ditanggung_bengkel' => ['boolean'],
            'alasan_ditanggung' => ['required_if:ditanggung_bengkel,1', 'nullable', 'string', 'min:10', 'max:255', 'regex:'.ValidasiNama::POLA],
        ], [
            'id_sparepart.required' => 'Harap pilih sparepart yang dipakai.',
            'id_sparepart.exists' => 'Sparepart yang dipilih tidak ditemukan.',
            'jumlah.required' => 'Harap isi jumlah pemakaian.',
            'jumlah.min' => 'Jumlah pemakaian minimal :min.',
            'jumlah.max' => 'Jumlah pemakaian maksimal :max per pencatatan.',
            'alasan.required' => 'Tulis alasan sparepart tambahan ini, supaya pelanggan tahu kenapa perlu diganti.',
            'alasan.min' => 'Alasan minimal :min karakter.',
            'alasan.max' => 'Alasan maksimal :max karakter.',
            'alasan.regex' => 'Alasan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
            'alasan_ditanggung.required_if' => 'Tulis alasan sparepart ditanggung bengkel.',
            'alasan_ditanggung.min' => 'Alasan minimal :min karakter.',
        ]);

        if ($ditanggung && $pesanan->servis_ulang < 1) {
            return $this->tolakAksi('Sparepart ditanggung bengkel hanya untuk pesanan yang sudah servis ulang.');
        }

        $detail = $this->sparepartService->catatPemakaian(
            $pesanan,
            (int) $data['id_sparepart'],
            (int) $data['jumlah'],
            $data['alasan'] ?? null,
            $ditanggung,
            $data['alasan_ditanggung'] ?? null,
        );
        $sparepart = $detail->sparepart;

        return response()->json([
            'status' => 'success',
            'message' => $detail->ditanggung_bengkel
                ? "{$sparepart->nama} dicatat dan ditanggung bengkel."
                : ($detail->menungguPersetujuan()
                    ? "{$sparepart->nama} dicatat dan menunggu persetujuan pelanggan. Stok berkurang setelah disetujui."
                    : "Pemakaian {$sparepart->nama} berhasil dicatat. Stok tersisa {$sparepart->fresh()->stok} {$sparepart->satuan}."),
        ]);
    }

    public function tandaiSparepartDitanggung(Request $request, Pesanan $pesanan, int $detail): JsonResponse
    {
        if ($alasan = $this->alasanTidakBolehMeninjau($pesanan)) {
            return $this->tolakAksi($alasan);
        }

        $ditanggung = $request->boolean('ditanggung');
        $request->merge(['alasan' => ValidasiNama::rapikan($request->input('alasan')) ?: null]);
        $data = $request->validate([
            'alasan' => [$ditanggung ? 'required' : 'nullable', 'string', 'min:10', 'max:255', 'regex:'.ValidasiNama::POLA],
        ], [
            'alasan.required' => 'Tulis alasan sparepart ditanggung bengkel.',
            'alasan.min' => 'Alasan minimal :min karakter.',
        ]);

        $sparepart = $this->sparepartService->tandaiDitanggung($pesanan, $detail, $ditanggung, $data['alasan'] ?? null);

        return response()->json([
            'status' => 'success',
            'message' => $ditanggung
                ? "{$sparepart->namaItem()} ditanggung bengkel, tagihan menjadi Rp 0."
                : "{$sparepart->namaItem()} kembali ditagihkan normal.",
        ]);
    }

    private function alasanTidakBolehMeninjau(Pesanan $pesanan): ?string
    {
        if ($pesanan->status === Pesanan::STATUS_SIAP_DICEK && $pesanan->servis_ulang >= 1) {
            return null;
        }

        if ($pesanan->status === Pesanan::STATUS_SELESAI && $pesanan->selesai_dengan_catatan
            && ! $pesanan->pembayaran?->sudahLunas()) {
            return null;
        }

        return 'Tagihan hanya bisa ditinjau saat Siap Dicek setelah servis ulang, atau sebelum pembayaran Selesai dengan Catatan.';
    }

    /** Batalkan sparepart; stok dikembalikan bila sudah sempat berkurang. */
    public function hapusSparepart(Pesanan $pesanan, int $detail): JsonResponse
    {
        if (! in_array($pesanan->status, Pesanan::STATUS_BOLEH_RINCIAN, true)) {
            return $this->tolakAksi($this->pesanRincianTerkunci($pesanan));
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
     * Buang baris layanan yang tidak dicentang, kosongkan slot kosong,
     * lalu rapikan keluhan sebelum divalidasi.
     */
    private function rapikanRincian(Request $request): array
    {
        $data = [];

        $detail = $request->input('detail_layanan');

        if (is_array($detail)) {
            $data['detail_layanan'] = array_values(array_filter(
                $detail,
                fn ($baris) => is_array($baris) && filled($baris['id_layanan'] ?? null),
            ));
        }

        if ($request->input('id_slot') === '') {
            $data['id_slot'] = null;
        }

        $data['keluhan'] = ValidasiNama::rapikan($request->input('keluhan'));

        return $data;
    }

    /** Rincian yang boleh diubah pada pesanan yang sudah ada (tanpa pelanggan). */
    private function aturanRincian(): array
    {
        return [
            'id_mobil' => ['required', 'integer', 'min:1', Rule::exists('tb_mobil', 'id_mobil')],
            'id_slot' => ['nullable', 'integer', 'min:1', Rule::exists('tb_slot_jadwal', 'id_slot')],
            'keluhan' => ['required', 'string', 'min:10', 'max:2000', 'regex:'.ValidasiNama::POLA],
            'detail_layanan' => ['nullable', 'array', 'max:20'],
            'detail_layanan.*.id_layanan' => [
                'required', 'integer', 'min:1', 'distinct',
                Rule::exists('tb_jenis_layanan', 'id_layanan')->where('aktif', true),
            ],
            'detail_layanan.*.jumlah' => ['required', 'integer', 'min:1', 'max:1'],
        ];
    }

    /** @return array<string, string> */
    private function pesanValidasi(): array
    {
        return [
            'id_pelanggan.required' => 'Pilih pelanggan terlebih dahulu.',
            'id_pelanggan.exists' => 'Pelanggan yang dipilih tidak ditemukan.',
            'id_mobil.required' => 'Pilih mobil pelanggan terlebih dahulu.',
            'id_mobil.exists' => 'Mobil yang dipilih tidak ditemukan.',
            'id_slot.exists' => 'Slot jadwal yang dipilih tidak ditemukan.',
            'keluhan.required' => 'Keluhan kendaraan wajib diisi.',
            'keluhan.min' => 'Keluhan minimal :min karakter.',
            'keluhan.max' => 'Keluhan maksimal :max karakter.',
            'keluhan.regex' => 'Keluhan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
            'detail_layanan.max' => 'Daftar layanan maksimal :max baris.',
            'detail_layanan.*.id_layanan.distinct' => 'Layanan yang sama tidak boleh dipilih dua kali.',
            'detail_layanan.*.id_layanan.exists' => 'Layanan yang dipilih tidak ditemukan atau sudah tidak aktif.',
            'detail_layanan.*.jumlah.min' => 'Jumlah layanan minimal 1.',
            'detail_layanan.*.jumlah.max' => 'Setiap layanan hanya dapat dipesan satu kali per mobil.',
        ];
    }

    /**
     * Pilihan untuk form buat/ubah pesanan. Slot hanya yang tersedia,
     * ditambah slot pesanan ini agar pilihan lamanya tetap tampil.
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

    private function pesanRincianTerkunci(Pesanan $pesanan): string
    {
        return 'Rincian hanya dapat diubah saat pesanan menunggu, diterima, atau dikerjakan. '
            ."Pesanan {$pesanan->kode_pesanan} berstatus {$pesanan->status}.";
    }

    /** Jumlah pesanan non-terminal yang sudah melewati deadline. */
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
