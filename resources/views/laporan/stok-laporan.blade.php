@php
    $ringkasanStok = $stok['ringkasan'];
@endphp

<section id="stok-laporan" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden">
    <header class="p-5 sm:p-6 border-b border-slate-100">
        <h2 class="text-lg font-bold text-[#1F3864]">Stok dan Pemakaian Sparepart</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            {{ $ringkasanStok['total_item'] }} item, {{ $ringkasanStok['stok_habis'] }} habis,
            {{ $ringkasanStok['stok_menipis'] }} menipis.
            Modal Rp {{ number_format($ringkasanStok['nilai_modal'], 0, ',', '.') }},
            nilai jual Rp {{ number_format($ringkasanStok['nilai_jual'], 0, ',', '.') }}.
        </p>
    </header>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-200/80">
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Sparepart</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-center">Terpakai</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-right">Nilai</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-center">Stok Sekarang</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 font-medium">
                @forelse ($stok['pemakaian'] as $item)
                    <tr class="hover:bg-slate-50/60 transition-colors">
                        <td class="py-3.5 px-4 text-slate-700">{{ $item['nama'] }}</td>
                        <td class="py-3.5 px-4 text-slate-700 text-center">
                            {{ $item['jumlah_terpakai'] }} {{ $item['satuan'] }}
                        </td>
                        <td class="py-3.5 px-4 text-slate-700 text-right">
                            Rp {{ number_format($item['nilai_terpakai'], 0, ',', '.') }}
                        </td>
                        <td class="py-3.5 px-4 text-slate-700 text-center">{{ $item['stok'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="py-12 px-6 text-center text-sm font-semibold text-slate-600">
                            Belum ada pemakaian pada periode ini
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <header class="p-5 sm:p-6 border-y border-slate-100">
        <h3 class="text-sm font-bold text-[#1F3864]">Stok Kritis</h3>
    </header>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-200/80">
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Sparepart</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-center">Stok / Minimal</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-center">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 font-medium">
                @forelse ($stok['stok_kritis'] as $item)
                    <tr class="hover:bg-slate-50/60 transition-colors">
                        <td class="py-3.5 px-4 text-slate-700">{{ $item['nama'] }}</td>
                        <td class="py-3.5 px-4 text-slate-700 text-center">
                            {{ $item['stok'] }} / {{ $item['stok_minimal'] }} {{ $item['satuan'] }}
                        </td>
                        <td class="py-3.5 px-4 text-center">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold border
                                {{ $item['status'] === 'habis' ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-amber-50 text-amber-700 border-amber-200' }}">
                                {{ ucfirst($item['status']) }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="py-12 px-6 text-center text-sm font-semibold text-slate-600">
                            Semua stok di atas batas minimal
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
