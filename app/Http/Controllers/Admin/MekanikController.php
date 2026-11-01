<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mekanik;
use App\Models\MekanikKeahlian;
use App\Models\Pesanan;
use App\Support\ValidasiNama;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Master data mekanik bengkel. Mekanik tidak punya akun login,
 * sehingga seluruh data dan progresnya dicatat oleh admin.
 */
class MekanikController extends Controller
{
    public function index(Request $request): View
    {
        $filter = [
            'q' => mb_substr(trim((string) $request->query('q')), 0, 100),
            'status' => in_array($request->query('status'), ['aktif', 'nonaktif'], true)
                ? (string) $request->query('status')
                : 'semua',
            'keahlian' => mb_substr(trim((string) ($request->query('keahlian') ?? $request->query('spesialis'))), 0, 50),
        ];

        // Ringkasan selalu dari seluruh mekanik, tidak ikut filter.
        $semua = $this->queryMekanik()->get();

        // Filter dikerjakan di database agar daftar tetap ringan saat data bertambah.
        $mekanik = $this->queryMekanik()
            ->when($filter['q'] !== '', fn ($query) => $query->where(fn ($sub) => $sub
                ->where('nama', 'like', "%{$filter['q']}%")
                ->orWhere('no_hp', 'like', "%{$filter['q']}%")
                ->orWhereHas('keahlian', fn ($k) => $k->where('keahlian', 'like', "%{$filter['q']}%"))))
            ->when($filter['status'] === 'aktif', fn ($query) => $query->where('aktif', true))
            ->when($filter['status'] === 'nonaktif', fn ($query) => $query->where('aktif', false))
            ->when($filter['keahlian'] !== '', fn ($query) => $query
                ->whereHas('keahlian', fn ($k) => $k->where('keahlian', $filter['keahlian'])))
            ->orderBy('nama')
            ->get();

        return view('mekanik.index', [
            'mekanik' => $mekanik,
            'filter' => $filter,
            'adaFilter' => $filter['q'] !== '' || $filter['keahlian'] !== '' || $filter['status'] !== 'semua',
            'ringkasan' => [
                'total_mekanik' => $semua->count(),
                'aktif' => $semua->where('aktif', true)->count(),
                'bertugas' => $semua->where('tugas_berjalan', '>', 0)->count(),
            ],
            'kosakataKeahlian' => $this->kosakataKeahlian(),
        ]);
    }

    /**
     * Aksi massal dari tampilan tabel: aktifkan, nonaktifkan, atau hapus.
     * Mekanik yang masih memegang pesanan aktif selalu dilewati, sama
     * seperti aturan tombol aksi satuan.
     */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate(
            [
                'aksi' => ['required', Rule::in(['aktif', 'nonaktif', 'hapus'])],
                'ids' => ['required', 'array', 'min:1'],
                'ids.*' => ['integer', Rule::exists('tb_mekanik', 'id_mekanik')->whereNull('deleted_at')],
            ],
            [
                'aksi.required' => 'Pilih aksi massal terlebih dahulu!',
                'aksi.in' => 'Aksi massal tidak dikenali!',
                'ids.required' => 'Pilih minimal satu mekanik terlebih dahulu!',
                'ids.min' => 'Pilih minimal satu mekanik terlebih dahulu!',
                'ids.*.exists' => 'Sebagian mekanik yang dipilih sudah tidak tersedia. Muat ulang halaman.',
            ],
        );

        $terpilih = $this->queryMekanik()->whereIn('id_mekanik', $data['ids'])->get();

        $berhasil = 0;
        $dilewati = 0;
        $riwayatTersimpan = 0;

        foreach ($terpilih as $mekanik) {
            if ($data['aksi'] === 'aktif') {
                if (! $mekanik->aktif) {
                    $mekanik->update(['aktif' => true]);
                    $berhasil++;
                }

                continue;
            }

            // Nonaktif maupun hapus ditolak selama mekanik masih bertugas.
            if ($mekanik->tugas_berjalan > 0) {
                $dilewati++;

                continue;
            }

            if ($data['aksi'] === 'nonaktif') {
                if ($mekanik->aktif) {
                    $mekanik->update(['aktif' => false]);
                    $berhasil++;
                }

                continue;
            }

            $riwayatTersimpan += $mekanik->pengerjaan()->count();
            $mekanik->delete();
            $berhasil++;
        }

        if ($berhasil === 0) {
            return response()->json([
                'status' => 'error',
                'message' => $dilewati > 0
                    ? "Tidak ada mekanik yang diproses. {$dilewati} mekanik masih mengerjakan pesanan, "
                        .'selesaikan atau alihkan tugasnya terlebih dahulu.'
                    : 'Tidak ada perubahan. Mekanik yang dipilih sudah memiliki status tersebut.',
            ], 422);
        }

        $label = match ($data['aksi']) {
            'aktif' => 'diaktifkan',
            'nonaktif' => 'dinonaktifkan',
            default => 'dihapus',
        };

        $pesan = "{$berhasil} mekanik berhasil {$label}.";

        if ($riwayatTersimpan > 0) {
            $pesan .= " {$riwayatTersimpan} riwayat pengerjaannya tetap tersimpan.";
        }

        if ($dilewati > 0) {
            $pesan .= " {$dilewati} mekanik dilewati karena masih mengerjakan pesanan.";
        }

        return response()->json(['status' => 'success', 'message' => $pesan]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($tolak = $this->tolakFormLama($request)) {
            return $tolak;
        }

        $request->merge(['nama' => $this->rapikanNama($request)]);
        $this->rapikanKeahlian($request);

        $data = $request->validate($this->aturanValidasi(), $this->pesanValidasi());

        $keahlian = $data['keahlian'];
        $mekanik = DB::transaction(function () use ($data, $keahlian): Mekanik {
            $mekanik = Mekanik::create([...$data, 'aktif' => true]);
            $mekanik->keahlian()->createMany($this->barisKeahlian($keahlian));

            return $mekanik;
        });

        return response()->json([
            'status' => 'success',
            'message' => "Mekanik {$mekanik->nama} berhasil ditambahkan.",
        ]);
    }

    public function update(Request $request, Mekanik $mekanik): JsonResponse
    {
        if ($tolak = $this->tolakFormLama($request)) {
            return $tolak;
        }

        $request->merge([
            'nama' => $this->rapikanNama($request),
            'aktif' => $request->boolean('aktif'),
        ]);
        $this->rapikanKeahlian($request);

        $data = $request->validate([
            ...$this->aturanValidasi($mekanik),
            'aktif' => ['required', 'boolean'],
        ], $this->pesanValidasi());

        if ($mekanik->aktif && ! $data['aktif'] && ($tolak = $this->tolakNonaktifSaatBertugas($mekanik))) {
            return $tolak;
        }

        $keahlian = $data['keahlian'];

        // Ganti seluruh keahlian dalam satu transaksi. Baris mekanik dikunci dulu
        // supaya dua admin yang menyimpan bersamaan berjalan bergantian.
        DB::transaction(function () use ($mekanik, $data, $keahlian): void {
            Mekanik::whereKey($mekanik->id_mekanik)->lockForUpdate()->first();
            $mekanik->update($data);
            $mekanik->keahlian()->delete();
            $mekanik->keahlian()->createMany($this->barisKeahlian($keahlian));
        });

        return response()->json([
            'status' => 'success',
            'message' => "Data mekanik {$mekanik->nama} berhasil diperbarui.",
        ]);
    }

    /** Aktifkan/nonaktifkan mekanik tanpa menghapus riwayat pengerjaannya. */
    public function toggle(Mekanik $mekanik): JsonResponse
    {
        if ($mekanik->aktif && ($tolak = $this->tolakNonaktifSaatBertugas($mekanik))) {
            return $tolak;
        }

        $mekanik->update(['aktif' => ! $mekanik->aktif]);

        $label = $mekanik->aktif ? 'diaktifkan' : 'dinonaktifkan';

        return response()->json([
            'status' => 'success',
            'message' => "Mekanik {$mekanik->nama} berhasil {$label}.",
        ]);
    }

    /** Soft delete agar nama mekanik tetap terbaca pada nota pelanggan lama. */
    public function destroy(Mekanik $mekanik): JsonResponse
    {
        $tugasBerjalan = $mekanik->jumlahTugasBerjalan();

        if ($tugasBerjalan > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "Mekanik {$mekanik->nama} sedang mengerjakan {$tugasBerjalan} pesanan. "
                    .'Selesaikan atau alihkan tugasnya terlebih dahulu sebelum dihapus.',
            ], 422);
        }

        $nama = $mekanik->nama;
        $totalPenugasan = $mekanik->pengerjaan()->count();

        $mekanik->delete();

        $pesan = $totalPenugasan > 0
            ? "Mekanik {$nama} berhasil dihapus. {$totalPenugasan} riwayat pengerjaannya tetap tersimpan."
            : "Mekanik {$nama} berhasil dihapus.";

        return response()->json(['status' => 'success', 'message' => $pesan]);
    }

    /** Daftar mekanik beserta keahlian, tugas berjalan, dan total penugasan. */
    private function queryMekanik(): Builder
    {
        return Mekanik::query()->with('keahlian')->withCount([
            'pengerjaan as tugas_berjalan' => function ($query) {
                $query->whereHas('pesanan', function ($q) {
                    $q->whereIn('status', [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN]);
                });
            },
            'pengerjaan as total_penugasan',
        ]);
    }

    /**
     * Aturan isian mekanik yang dipakai form tambah dan form ubah.
     *
     * @return array<string, array<int, mixed>>
     */
    private function aturanValidasi(?Mekanik $mekanik = null): array
    {
        return [
            'nama' => ['required', 'string', 'min:4', 'max:40', 'regex:'.ValidasiNama::POLA, 'regex:/\p{L}/u', ValidasiNama::aturanUnik(Mekanik::class, 'nama', $mekanik?->id_mekanik)],
            'keahlian' => ['required', 'array', 'min:1', 'max:4'],
            'keahlian.*' => ['required', 'string', 'min:3', 'max:20', 'regex:'.ValidasiNama::POLA, 'regex:/\p{L}/u', 'distinct'],
            'no_hp' => ['required', ValidasiNama::ATURAN_NO_HP],
        ];
    }

    /** @return array<string, string> */
    private function pesanValidasi(): array
    {
        return [
            'nama.required' => 'Field nama harus diisi!',
            'nama.min' => 'Nama mekanik minimal 4 karakter!',
            'nama.max' => 'Nama mekanik maksimal 40 karakter!',
            'nama.regex' => 'Nama mekanik harus mengandung huruf dan tidak boleh memakai simbol seperti #, $, %, @, atau { }.',
            'keahlian.required' => 'Pilih minimal satu keahlian mekanik.',
            'keahlian.min' => 'Pilih minimal satu keahlian mekanik.',
            'keahlian.max' => 'Maksimal 4 keahlian per mekanik.',
            'keahlian.*.min' => 'Keahlian minimal 3 karakter.',
            'keahlian.*.max' => 'Keahlian maksimal 20 karakter.',
            'keahlian.*.regex' => 'Keahlian hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
            'keahlian.*.distinct' => 'Keahlian :input dipilih dua kali.',
            'no_hp.required' => 'Field nomor hp mekanik harus diisi!',
            'no_hp.digits_between' => 'Nomor HP harus berupa angka 10–13 digit!',
        ];
    }

    /** Buang spasi tepi nama, tanpa memaksa kapitalisasi. */
    private function rapikanNama(Request $request): mixed
    {
        return is_string($request->nama) ? trim($request->nama) : $request->nama;
    }

    /**
     * Rapikan semua keahlian lalu samakan ejaannya dengan kosakata yang ada,
     * supaya "Mesin" dan " mesin" tidak jadi dua keahlian berbeda.
     */
    private function rapikanKeahlian(Request $request): void
    {
        $kosakata = $this->kosakataKeahlian();
        $kunci = fn (string $nilai): string => preg_replace('/[\s\-]+/u', '', $nilai);

        $keahlian = collect($request->input('keahlian', []))
            ->filter(fn ($nilai): bool => is_string($nilai))
            ->map(fn (string $nilai): string => trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($nilai))))
            ->map(fn (string $nilai): string => $kosakata->first(
                fn (string $ada): bool => $kunci($ada) === $kunci($nilai)
            ) ?? $nilai)
            ->values()
            ->all();

        $request->merge(['keahlian' => $keahlian]);
    }

    /**
     * Form dari halaman versi lama masih mengirim satu `spesialis`.
     * Tolak dengan pesan jelas daripada menyimpan data yang salah.
     */
    private function tolakFormLama(Request $request): ?JsonResponse
    {
        if (! $request->has('spesialis') || $request->has('keahlian')) {
            return null;
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Halaman ini versi lama. Muat ulang halaman lalu simpan lagi.',
        ], 422);
    }

    /**
     * @param  array<int, string>  $keahlian
     * @return array<int, array{keahlian: string}>
     */
    private function barisKeahlian(array $keahlian): array
    {
        return array_map(fn (string $nilai): array => ['keahlian' => $nilai], $keahlian);
    }

    /**
     * Kosakata keahlian dari mekanik yang belum dihapus (aktif maupun tidak).
     *
     * @return Collection<int, string>
     */
    private function kosakataKeahlian(): Collection
    {
        return MekanikKeahlian::query()
            ->whereHas('mekanik')
            ->distinct()
            ->orderBy('keahlian')
            ->pluck('keahlian');
    }

    /** Tolak penonaktifan selama mekanik masih memegang pesanan aktif. */
    private function tolakNonaktifSaatBertugas(Mekanik $mekanik): ?JsonResponse
    {
        $tugasBerjalan = $mekanik->jumlahTugasBerjalan();

        if ($tugasBerjalan === 0) {
            return null;
        }

        return response()->json([
            'status' => 'error',
            'message' => "Mekanik {$mekanik->nama} masih mengerjakan {$tugasBerjalan} pesanan dan tidak dapat dinonaktifkan. "
                .'Selesaikan tugasnya terlebih dahulu.',
        ], 422);
    }
}
