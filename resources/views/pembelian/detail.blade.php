@php
    $utang = $pembelian->status_bayar === \App\Models\Pembelian::STATUS_UTANG;
    $batal = $pembelian->sudahDibatalkan();
@endphp

<x-layout-admin title="Detail Pembelian | PMM AutoCare"
    description="Rincian nota pembelian sparepart"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 flex flex-col lg:flex-row lg:items-start justify-between gap-4">
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Nota pembelian</p>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">{{ $pembelian->kode_pembelian }}</h1>
            <p class="text-slate-500 text-sm mt-1">{{ $pembelian->tanggal->translatedFormat('d M Y') }} · {{ $pembelian->pemasok?->nama }}</p>
        </div>
        <div class="flex flex-col items-start lg:items-end gap-2">
            @if ($batal)
                <span class="inline-flex px-3 py-1 rounded-lg text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200">Dibatalkan</span>
            @elseif (! $utang)
                <span class="inline-flex px-3 py-1 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 border border-slate-200">Tunai</span>
            @elseif ($pembelian->dibayar_at)
                <span class="inline-flex px-3 py-1 rounded-lg text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Utang lunas</span>
            @else
                <span class="inline-flex px-3 py-1 rounded-lg text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                    Utang · jatuh tempo {{ $pembelian->jatuh_tempo?->translatedFormat('d M Y') }}
                </span>
            @endif
            <a href="{{ route('admin.pembelian.index') }}" class="text-xs font-semibold text-[#1F3864] hover:underline">Kembali ke daftar</a>
        </div>
    </header>

    @if (session('sukses'))
        <p class="text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3">{{ session('sukses') }}</p>
    @endif
    @if (session('gagal'))
        <p class="text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3">{{ session('gagal') }}</p>
    @endif

    <section class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Pemasok</p>
            <p class="font-semibold text-slate-800 mt-1">{{ $pembelian->pemasok?->nama ?? '-' }}</p>
            <p class="text-slate-500">{{ $pembelian->pemasok?->no_hp }}</p>
        </div>
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Dicatat oleh</p>
            <p class="font-semibold text-slate-800 mt-1">{{ $pembelian->pencatat?->name ?? '-' }}</p>
        </div>
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Dibayar</p>
            <p class="font-semibold text-slate-800 mt-1">
                {{ $pembelian->dibayar_at ? $pembelian->dibayar_at->translatedFormat('d M Y H:i') : 'Belum' }}
            </p>
        </div>
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Total</p>
            <p class="font-extrabold text-[#1F3864] text-lg mt-1">Rp {{ number_format((float) $pembelian->total, 0, ',', '.') }}</p>
        </div>
        @if ($pembelian->catatan)
            <div class="sm:col-span-2 lg:col-span-4">
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Catatan</p>
                <p class="text-slate-700 mt-1">{{ $pembelian->catatan }}</p>
            </div>
        @endif
        @if ($batal)
            <div class="sm:col-span-2 lg:col-span-4">
                <p class="text-xs font-bold uppercase tracking-wider text-rose-600">Alasan pembatalan</p>
                <p class="text-rose-800 mt-1">{{ $pembelian->alasan_batal }}</p>
            </div>
        @endif
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden">
        <header class="p-5 border-b border-slate-100">
            <h2 class="text-lg font-bold text-[#1F3864]">Item</h2>
        </header>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider">
                        <th class="py-3 px-4">Sparepart</th>
                        <th class="py-3 px-4 text-center">Jumlah</th>
                        <th class="py-3 px-4 text-right">Harga beli</th>
                        <th class="py-3 px-4 text-right">Subtotal</th>
                        <th class="py-3 px-4 text-center">Stok sebelum → sesudah</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium">
                    @foreach ($pembelian->detail as $baris)
                        <tr>
                            <td class="py-3 px-4">
                                {{ $baris->sparepart?->nama ?? '-' }}
                                <span class="block text-xs text-slate-400">{{ $baris->sparepart?->satuan }}</span>
                            </td>
                            <td class="py-3 px-4 text-center">{{ $baris->jumlah }}</td>
                            <td class="py-3 px-4 text-right">Rp {{ number_format((float) $baris->harga_beli, 0, ',', '.') }}</td>
                            <td class="py-3 px-4 text-right font-semibold">Rp {{ number_format((float) $baris->subtotal, 0, ',', '.') }}</td>
                            <td class="py-3 px-4 text-center text-slate-600">{{ $baris->stok_sebelum }} → {{ $baris->stok_sesudah }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @can('kelola-panel')
        @unless ($batal)
            <section class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 flex flex-col lg:flex-row gap-4 lg:items-end justify-between">
                @if ($utang && ! $pembelian->dibayar_at)
                    <form method="POST" action="{{ route('admin.pembelian.lunas', $pembelian) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit"
                            class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold">
                            Tandai lunas
                        </button>
                    </form>
                @else
                    <p class="text-sm text-slate-500">Tidak ada aksi pembayaran untuk nota ini.</p>
                @endif

                <form method="POST" action="{{ route('admin.pembelian.destroy', $pembelian) }}" class="flex flex-col sm:flex-row gap-2 sm:items-end">
                    @csrf
                    @method('DELETE')
                    <label class="flex flex-col gap-1 text-xs font-bold text-slate-600 uppercase tracking-wider">
                        Batalkan pembelian
                        <input type="text" name="alasan" minlength="10" maxlength="255" required
                            placeholder="Alasan, misalnya salah input nota"
                            class="w-72 text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2">
                    </label>
                    <button type="submit"
                        class="px-4 py-2.5 rounded-xl border border-rose-300 text-rose-700 text-sm font-semibold hover:bg-rose-50">
                        Batalkan
                    </button>
                </form>
            </section>
        @endunless
    @endcan
</x-layout-admin>
