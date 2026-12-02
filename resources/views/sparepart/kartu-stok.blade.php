@php
    $badge = function (string $jenis): array {
        return match ($jenis) {
            \App\Models\GerakanStok::JENIS_MASUK => ['Masuk', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
            \App\Models\GerakanStok::JENIS_KELUAR => ['Keluar', 'bg-rose-50 text-rose-700 border-rose-200'],
            default => ['Koreksi', 'bg-amber-50 text-amber-800 border-amber-200'],
        };
    };
@endphp

<x-layout-admin title="Kartu Stok | PMM AutoCare"
    description="Riwayat perubahan stok satu sparepart"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Kartu stok</p>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">{{ $sparepart->nama }}</h1>
            <p class="text-slate-500 text-sm mt-1">
                Stok sekarang {{ $sparepart->stok }} {{ $sparepart->satuan }} ·
                modal Rp {{ number_format((float) $sparepart->harga_beli, 0, ',', '.') }} ·
                jual Rp {{ number_format((float) $sparepart->harga, 0, ',', '.') }}
            </p>
        </div>
        <a href="{{ route('admin.sparepart.index') }}" class="text-xs font-semibold text-[#1F3864] hover:underline">
            Kembali ke master sparepart
        </a>
    </header>

    @if (session('sukses'))
        <p class="text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3">{{ session('sukses') }}</p>
    @endif
    @if ($errors->any())
        <ul class="text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3 space-y-1">
            @foreach ($errors->all() as $pesan)
                <li>{{ $pesan }}</li>
            @endforeach
        </ul>
    @endif

    @can('kelola-panel')
        <section class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
            <form method="POST" action="{{ route('admin.sparepart.koreksi-stok', $sparepart) }}"
                class="flex flex-col sm:flex-row gap-3 sm:items-end">
                @csrf
                @method('PATCH')
                <label class="flex flex-col gap-1 text-xs font-bold text-slate-600 uppercase tracking-wider">
                    Stok baru
                    <input type="number" name="stok" min="0" max="{{ \App\Models\Sparepart::STOK_MAKS }}" required
                        value="{{ old('stok', $sparepart->stok) }}"
                        class="w-32 text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800">
                </label>
                <label class="flex flex-col gap-1 text-xs font-bold text-slate-600 uppercase tracking-wider flex-1">
                    Alasan koreksi
                    <input type="text" name="alasan" minlength="10" maxlength="255" required
                        value="{{ old('alasan') }}" placeholder="Misalnya hasil stok opname atau barang rusak"
                        class="text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800">
                </label>
                <button type="submit"
                    class="px-4 py-2.5 rounded-xl bg-[#1F3864] hover:bg-[#152747] text-white text-sm font-semibold">
                    Koreksi stok
                </button>
            </form>
        </section>
    @endcan

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider">
                        <th class="py-3 px-4">Waktu</th>
                        <th class="py-3 px-4 text-center">Jenis</th>
                        <th class="py-3 px-4 text-center">Jumlah</th>
                        <th class="py-3 px-4 text-center">Stok</th>
                        <th class="py-3 px-4">Sumber</th>
                        <th class="py-3 px-4">Keterangan</th>
                        <th class="py-3 px-4">Dicatat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium">
                    @forelse ($gerakan as $baris)
                        @php [$label, $kelas] = $badge($baris->jenis); @endphp
                        <tr>
                            <td class="py-3 px-4 whitespace-nowrap">{{ $baris->waktu->translatedFormat('d M Y H:i') }}</td>
                            <td class="py-3 px-4 text-center">
                                <span class="inline-flex px-2.5 py-0.5 rounded-md text-xs font-semibold border {{ $kelas }}">
                                    {{ $label }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-center font-semibold">
                                {{ $baris->jenis === \App\Models\GerakanStok::JENIS_KELUAR ? '-' : '+' }}{{ $baris->jumlah }}
                            </td>
                            <td class="py-3 px-4 text-center text-slate-600">
                                {{ $baris->stok_sebelum }} → {{ $baris->stok_sesudah }}
                            </td>
                            <td class="py-3 px-4 text-slate-600">{{ ucfirst($baris->sumber) }}</td>
                            <td class="py-3 px-4 text-slate-600">{{ $baris->keterangan ?: '-' }}</td>
                            <td class="py-3 px-4 text-slate-500">{{ $baris->pencatat?->name ?? 'sistem' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-12 px-6 text-center text-sm font-semibold text-slate-600">
                                Belum ada perubahan stok tercatat
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-100">{{ $gerakan->links() }}</div>
    </section>
</x-layout-admin>
