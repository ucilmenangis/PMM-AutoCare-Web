@php
    $ringkasanBeli = $pembelian['ringkasan'];
@endphp

<section id="pembelian-laporan" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden">
    <header class="p-5 sm:p-6 border-b border-slate-100">
        <h2 class="text-lg font-bold text-[#1F3864]">Pembelian Sparepart</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            {{ $ringkasanBeli['jumlah_nota'] }} nota ·
            tunai Rp {{ number_format($ringkasanBeli['tunai'], 0, ',', '.') }} ·
            utang Rp {{ number_format($ringkasanBeli['utang'], 0, ',', '.') }}
            @if ($ringkasanBeli['utang_belum_lunas'] > 0)
                ({{ number_format($ringkasanBeli['utang_belum_lunas'], 0, ',', '.') }} belum lunas)
            @endif
        </p>
    </header>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-200/80">
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Pemasok</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-center">Nota</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-right">Total Beli</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 font-medium">
                @forelse ($pembelian['per_pemasok'] as $baris)
                    <tr class="hover:bg-slate-50/60 transition-colors">
                        <td class="py-3.5 px-4 text-slate-700">{{ $baris['nama'] }}</td>
                        <td class="py-3.5 px-4 text-slate-700 text-center">{{ $baris['jumlah_nota'] }}</td>
                        <td class="py-3.5 px-4 text-slate-700 text-right">
                            Rp {{ number_format($baris['total'], 0, ',', '.') }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="py-12 px-6 text-center text-sm font-semibold text-slate-600">
                            Belum ada pembelian pada periode ini
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
