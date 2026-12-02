@php
    $rupiah = fn ($nilai) => 'Rp '.number_format((float) $nilai, 0, ',', '.');
@endphp

<x-layout-admin title="Saran Pembelian | PMM AutoCare"
    description="Sparepart yang stoknya perlu dibeli lagi"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">Saran Pembelian</h1>
            <p class="text-slate-500 text-sm mt-1">Sparepart yang stoknya sudah menyentuh batas minimal.</p>
        </div>
        @can('kelola-panel')
            <a href="{{ route('admin.pembelian.create') }}"
                class="inline-flex items-center justify-center px-4 py-2.5 bg-[#1F3864] hover:bg-[#152747] text-white text-sm font-semibold rounded-xl">
                Catat Pembelian
            </a>
        @endcan
    </header>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider">
                        <th class="py-3 px-4">Sparepart</th>
                        <th class="py-3 px-4 text-center">Stok</th>
                        <th class="py-3 px-4 text-center">Minimal</th>
                        <th class="py-3 px-4 text-center">Saran beli</th>
                        <th class="py-3 px-4 text-right">Harga beli terakhir</th>
                        <th class="py-3 px-4 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium">
                    @forelse ($daftar as $baris)
                        @php $item = $baris['sparepart']; @endphp
                        <tr>
                            <td class="py-3 px-4">
                                {{ $item->nama }}
                                <span class="block text-xs text-slate-400">{{ $item->satuan }}</span>
                            </td>
                            <td class="py-3 px-4 text-center">{{ $item->stok }}</td>
                            <td class="py-3 px-4 text-center">{{ $item->stok_minimal }}</td>
                            <td class="py-3 px-4 text-center font-bold text-[#1F3864]">{{ $baris['saran_jumlah'] }}</td>
                            <td class="py-3 px-4 text-right">{{ $rupiah($item->harga_beli) }}</td>
                            <td class="py-3 px-4 text-center">
                                @if ($item->stok === 0)
                                    <span class="inline-flex px-2.5 py-0.5 rounded-md text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200">Habis</span>
                                @else
                                    <span class="inline-flex px-2.5 py-0.5 rounded-md text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">Menipis</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12 px-6 text-center text-sm font-semibold text-slate-600">
                                Semua stok di atas batas minimal
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layout-admin>
