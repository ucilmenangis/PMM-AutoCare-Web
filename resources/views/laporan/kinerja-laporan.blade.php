@php
    $ringkasanKinerja = $kinerja['ringkasan'];
@endphp

<section id="kinerja-laporan" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden">
    <header class="p-5 sm:p-6 border-b border-slate-100">
        <h2 class="text-lg font-bold text-[#1F3864]">Kinerja Mekanik</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            {{ $ringkasanKinerja['total_pesanan_unik'] }} pesanan unik,
            {{ $ringkasanKinerja['total_penugasan'] }} penugasan.
        </p>
    </header>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-200/80">
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Mekanik</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-center">Pesanan</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-center">Selesai</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-right">Total Jam</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-right">Rata-rata</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-center">Berjalan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 font-medium">
                @forelse ($kinerja['daftar'] as $mekanik)
                    <tr class="hover:bg-slate-50/60 transition-colors">
                        <td class="py-3.5 px-4 text-slate-700">
                            {{ $mekanik['nama'] }}
                            <span class="text-xs text-slate-400 block">
                                PJ {{ $mekanik['sebagai_penanggung_jawab'] }}
                                @if ($mekanik['dihapus'])
                                    &middot; dihapus
                                @elseif (! $mekanik['aktif'])
                                    &middot; nonaktif
                                @endif
                            </span>
                        </td>
                        <td class="py-3.5 px-4 text-slate-700 text-center">{{ $mekanik['jumlah_pesanan'] }}</td>
                        <td class="py-3.5 px-4 text-slate-700 text-center">{{ $mekanik['pesanan_selesai'] }}</td>
                        <td class="py-3.5 px-4 text-slate-700 text-right whitespace-nowrap">
                            {{ intdiv($mekanik['total_menit'], 60) }} jam
                            {{ $mekanik['total_menit'] % 60 }} mnt
                        </td>
                        <td class="py-3.5 px-4 text-slate-700 text-right whitespace-nowrap">
                            {{ $mekanik['rata_rata_menit'] }} mnt
                        </td>
                        <td class="py-3.5 px-4 text-slate-700 text-center">{{ $mekanik['sedang_berjalan'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-12 px-6 text-center text-sm font-semibold text-slate-600">
                            Belum ada pengerjaan pada periode ini
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
