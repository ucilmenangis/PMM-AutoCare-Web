<!-- ================== TABEL LAPORAN HARIAN ================== -->
<section id="tabel-laporan" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden space-y-4">
    <header class="p-5 sm:p-6 border-b border-slate-100">
        <h2 class="text-lg font-bold text-[#1F3864]">Rincian Harian</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            Hanya hari yang ada pesanan masuk, pengerjaan dimulai, atau pembayaran lunas pada periode {{ $rentang['label'] }}.
            Pendapatan dihitung pada tanggal pembayaran dicatat lunas.
        </p>
    </header>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-200/80">
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Tanggal</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Pesanan Masuk</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Mulai Dikerjakan</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Transaksi Lunas</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Pendapatan</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Non-Tunai</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 font-medium">
                @forelse ($harian as $baris)
                    <tr class="hover:bg-slate-50/60 transition-colors">
                        <td class="py-3.5 px-4 whitespace-nowrap font-semibold text-[#1F3864]">
                            {{ \Carbon\Carbon::parse($baris['tanggal'])->translatedFormat('d M Y') }}
                        </td>
                        <td class="py-3.5 px-4 whitespace-nowrap text-slate-700">{{ $baris['pesanan'] }}</td>
                        <td class="py-3.5 px-4 whitespace-nowrap text-slate-700">{{ $baris['pengerjaan'] }}</td>
                        <td class="py-3.5 px-4 whitespace-nowrap text-slate-700">{{ $baris['transaksi'] }}</td>
                        <td class="py-3.5 px-4 whitespace-nowrap text-emerald-700 font-semibold">
                            Rp {{ number_format((float) $baris['pendapatan'], 0, ',', '.') }}
                        </td>
                        <td class="py-3.5 px-4 whitespace-nowrap">
                            @if ($baris['transaksi'] > 0)
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold border
                                    {{ $baris['rasio_non_tunai'] >= 50 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200' }}">
                                    {{ $baris['rasio_non_tunai'] }}%
                                </span>
                            @else
                                <span class="text-slate-400">-</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-12 px-6 text-center text-sm font-semibold text-slate-600">
                            Belum ada pesanan, pengerjaan, atau pembayaran pada periode ini
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
