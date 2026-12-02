{{-- Tabel pemasok + pencarian; aksi ubah/toggle/hapus ditangani app.js lewat data-url. --}}
<section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden">
    <header class="p-5 sm:p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-bold text-[#1F3864]">Daftar Pemasok</h2>
            <p class="text-xs text-slate-500 mt-0.5">{{ $pemasok->total() }} pemasok terdaftar.</p>
        </div>

        <form method="GET" action="{{ route('admin.pemasok.index') }}" class="flex gap-2 w-full sm:w-auto">
            <label for="cari-pemasok" class="sr-only">Cari pemasok</label>
            <div class="relative flex-1 sm:w-72">
                <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </span>
                <input type="search" id="cari-pemasok" name="q" value="{{ $pencarian }}"
                    placeholder="Cari nama, no HP, atau alamat"
                    class="w-full pl-9 pr-3 py-2 text-sm bg-slate-50 border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white">
            </div>
            <button type="submit"
                class="px-4 py-2 rounded-xl bg-[#1F3864] hover:bg-[#152747] text-white text-sm font-semibold transition-colors">
                Cari
            </button>
        </form>
    </header>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <caption class="sr-only">Daftar pemasok beserta kontak dan jumlah pembelian</caption>
            <thead>
                <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-200/80">
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Nama</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">No HP</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-center">Komisi</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Alamat</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-center">Pembelian</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-center">Status</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 font-medium">
                @forelse ($pemasok as $item)
                    <tr class="hover:bg-slate-50/60 transition-colors">
                        <td class="py-3.5 px-4">
                            <span class="font-bold text-[#1F3864]">{{ $item->nama }}</span>
                            @if ($item->catatan)
                                <span class="block text-[11px] text-slate-400">{{ $item->catatan }}</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 whitespace-nowrap text-slate-600">{{ $item->no_hp ?: '—' }}</td>
                        <td class="py-3.5 px-4 text-center text-slate-700 font-semibold">{{ (float) $item->komisi_persen }}%</td>
                        <td class="py-3.5 px-4 text-slate-600">{{ $item->alamat ?: '—' }}</td>
                        <td class="py-3.5 px-4 text-center text-slate-700">{{ $item->pembelian_count }}</td>
                        <td class="py-3.5 px-4 text-center">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border
                                {{ $item->aktif ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $item->aktif ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                {{ $item->aktif ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="py-3.5 px-4">
                            @can('kelola-panel')
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button"
                                        class="btn-edit-pemasok inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-slate-100 text-slate-700 hover:bg-[#1F3864] hover:text-white transition-all cursor-pointer"
                                        title="Ubah data pemasok"
                                        data-nama="{{ $item->nama }}"
                                        data-no-hp="{{ $item->no_hp }}"
                                        data-komisi="{{ (float) $item->komisi_persen }}"
                                        data-alamat="{{ $item->alamat }}"
                                        data-catatan="{{ $item->catatan }}"
                                        data-aktif="{{ $item->aktif ? '1' : '0' }}"
                                        data-url="{{ route('admin.pemasok.update', $item) }}">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path>
                                        </svg>
                                        <span>Ubah</span>
                                    </button>

                                    <button type="button"
                                        class="btn-toggle-pemasok inline-flex items-center px-3 py-1.5 text-xs font-semibold rounded-xl bg-slate-100 text-slate-700 hover:bg-amber-100 hover:text-amber-800 transition-all cursor-pointer"
                                        title="{{ $item->aktif ? 'Nonaktifkan pemasok' : 'Aktifkan pemasok' }}"
                                        data-nama="{{ $item->nama }}"
                                        data-aktif="{{ $item->aktif ? '1' : '0' }}"
                                        data-url="{{ route('admin.pemasok.toggle', $item) }}">
                                        {{ $item->aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>

                                    @if ($item->pembelian_count > 0)
                                        <button type="button" disabled
                                            class="inline-flex items-center px-3 py-1.5 text-xs font-semibold rounded-xl bg-slate-100 text-slate-400 cursor-not-allowed"
                                            title="Tidak dapat dihapus: sudah dipakai pada {{ $item->pembelian_count }} pembelian. Nonaktifkan saja.">
                                            Hapus
                                        </button>
                                    @else
                                        <button type="button"
                                            class="btn-hapus-pemasok inline-flex items-center px-3 py-1.5 text-xs font-semibold rounded-xl bg-rose-50 text-rose-700 hover:bg-rose-100 transition-all cursor-pointer"
                                            title="Hapus pemasok"
                                            data-nama="{{ $item->nama }}"
                                            data-url="{{ route('admin.pemasok.destroy', $item) }}">
                                            Hapus
                                        </button>
                                    @endif
                                </div>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="py-14 px-6 text-center">
                            <p class="text-sm font-semibold text-slate-600">
                                {{ $pencarian !== '' ? 'Pemasok dengan kata kunci itu tidak ditemukan.' : 'Belum ada pemasok.' }}
                            </p>
                            @can('kelola-panel')
                                <button type="button"
                                    class="btn-open-tambah-pemasok mt-3 inline-flex items-center gap-2 px-4 py-2 bg-[#1F3864] text-white text-xs font-semibold rounded-xl hover:bg-[#152747]">
                                    Tambah pemasok pertama
                                </button>
                            @endcan
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($pemasok->hasPages())
        <div class="p-4 border-t border-slate-100">{{ $pemasok->links() }}</div>
    @endif
</section>
