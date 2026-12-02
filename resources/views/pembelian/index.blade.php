@php
    $badge = function ($row): array {
        if ($row->sudahDibatalkan()) {
            return ['Dibatalkan', 'bg-rose-50 text-rose-700 border-rose-200'];
        }
        if ($row->status_bayar === \App\Models\Pembelian::STATUS_UTANG) {
            return $row->dibayar_at === null
                ? ['Utang', 'bg-amber-50 text-amber-800 border-amber-200']
                : ['Lunas', 'bg-emerald-50 text-emerald-700 border-emerald-200'];
        }

        return ['Tunai', 'bg-slate-100 text-slate-700 border-slate-200'];
    };
@endphp

<x-layout-admin title="Pembelian Sparepart | PMM AutoCare"
    description="Catatan pembelian sparepart ke pemasok"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <header id="header-pembelian"
        class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">Pembelian Sparepart</h1>
            <p class="text-slate-500 text-sm mt-1">Barang masuk dari pemasok. Stok bertambah saat nota disimpan.</p>
        </div>
        @can('kelola-panel')
            <a href="{{ route('admin.pembelian.create') }}"
                class="inline-flex items-center justify-center px-4 py-2.5 bg-[#1F3864] hover:bg-[#152747] text-white text-sm font-semibold rounded-xl transition-colors">
                Catat Pembelian
            </a>
        @endcan
    </header>

    @if (session('sukses'))
        <p class="text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3">
            {{ session('sukses') }}
        </p>
    @endif
    @if (session('gagal'))
        <p class="text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3">
            {{ session('gagal') }}
        </p>
    @endif

    <form method="GET" action="{{ route('admin.pembelian.index') }}"
        class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
        <label class="flex flex-col gap-1 text-xs font-bold text-slate-600 uppercase tracking-wider">
            Mulai
            <input type="date" name="mulai" value="{{ $filter['mulai'] }}"
                class="text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800">
        </label>
        <label class="flex flex-col gap-1 text-xs font-bold text-slate-600 uppercase tracking-wider">
            Selesai
            <input type="date" name="selesai" value="{{ $filter['selesai'] }}"
                class="text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800">
        </label>
        <label class="flex flex-col gap-1 text-xs font-bold text-slate-600 uppercase tracking-wider">
            Pemasok
            <select name="id_pemasok" class="text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800">
                <option value="">Semua pemasok</option>
                @foreach ($daftarPemasok as $item)
                    <option value="{{ $item->id_pemasok }}" @selected($filter['id_pemasok'] === $item->id_pemasok)>
                        {{ $item->nama }}
                    </option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-1 text-xs font-bold text-slate-600 uppercase tracking-wider">
            Status
            <select name="status_bayar" class="text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800">
                <option value="">Semua status</option>
                <option value="tunai" @selected($filter['status_bayar'] === 'tunai')>Tunai</option>
                <option value="utang" @selected($filter['status_bayar'] === 'utang')>Utang</option>
            </select>
        </label>
        <button type="submit"
            class="px-4 py-2.5 bg-[#1F3864] hover:bg-[#152747] text-white text-sm font-semibold rounded-xl transition-colors">
            Terapkan
        </button>
    </form>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-200/80">
                        <th class="py-3.5 px-4">Kode</th>
                        <th class="py-3.5 px-4">Tanggal</th>
                        <th class="py-3.5 px-4">Pemasok</th>
                        <th class="py-3.5 px-4 text-right">Total</th>
                        <th class="py-3.5 px-4 text-center">Status</th>
                        <th class="py-3.5 px-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium">
                    @forelse ($pembelian as $row)
                        @php [$label, $kelas] = $badge($row); @endphp
                        <tr class="hover:bg-slate-50/60 transition-colors">
                            <td class="py-3.5 px-4 font-semibold text-[#1F3864]">{{ $row->kode_pembelian }}</td>
                            <td class="py-3.5 px-4">{{ $row->tanggal->translatedFormat('d M Y') }}</td>
                            <td class="py-3.5 px-4">{{ $row->pemasok?->nama ?? '-' }}</td>
                            <td class="py-3.5 px-4 text-right">Rp {{ number_format((float) $row->total, 0, ',', '.') }}</td>
                            <td class="py-3.5 px-4 text-center">
                                <span class="inline-flex px-2.5 py-0.5 rounded-md text-xs font-semibold border {{ $kelas }}">
                                    {{ $label }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <a href="{{ route('admin.pembelian.show', $row) }}"
                                    class="text-xs font-semibold text-[#1F3864] hover:underline">Lihat</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12 px-6 text-center text-sm font-semibold text-slate-600">
                                Belum ada pembelian pada filter ini
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-100">{{ $pembelian->links() }}</div>
    </section>

    <p class="text-xs text-slate-500">
        Saran barang yang perlu dibeli:
        <a href="{{ route('admin.pembelian.saran') }}" class="font-semibold text-[#1F3864] hover:underline">lihat saran pembelian</a>.
    </p>
</x-layout-admin>
