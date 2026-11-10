<section id="tabel-layanan" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden"
    aria-labelledby="judul-tabel-layanan">
    <header class="p-5 sm:p-6 border-b border-slate-100 flex flex-col lg:flex-row lg:items-end justify-between gap-3">
        <div>
            <h2 id="judul-tabel-layanan" class="text-lg font-bold text-[#1F3864]">Daftar Layanan</h2>
            <p class="text-xs text-slate-500 mt-0.5">Layanan aktif ditawarkan di aplikasi dan form pesanan</p>
        </div>
        <form method="get" action="{{ route('admin.layanan.index') }}" class="flex items-center gap-2 text-sm" role="search">
            <label for="cari-layanan" class="sr-only">Cari layanan</label>
            <input type="search" id="cari-layanan" name="q" value="{{ $pencarian }}" maxlength="100"
                placeholder="Cari nama atau kategori…"
                class="flex-1 lg:w-64 px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-700 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1F3864]">
            <button type="submit"
                class="px-3 py-2 bg-[#1F3864] text-white rounded-lg font-semibold hover:bg-[#152747] transition-colors cursor-pointer whitespace-nowrap">
                Cari
            </button>
            @if ($pencarian)
                <a href="{{ route('admin.layanan.index') }}"
                    class="px-3 py-2 bg-white text-slate-600 border border-slate-300 rounded-lg font-semibold hover:bg-slate-100 transition-colors whitespace-nowrap">
                    Reset
                </a>
            @endif
        </form>
    </header>

    @if ($layanan->isEmpty() && $pencarian)
        <div class="py-14 px-6 text-center">
            <p class="text-sm font-bold text-slate-700">Layanan "{{ $pencarian }}" tidak ditemukan</p>
            <p class="text-xs text-slate-500 mt-1">Periksa ejaan atau cari dengan kata lain.</p>
        </div>
    @elseif ($layanan->isEmpty())
        <div class="py-14 px-6 text-center">
            <p class="text-sm font-bold text-slate-700">Belum ada data layanan</p>
            <p class="text-xs text-slate-500 mt-1">Tambahkan layanan supaya pelanggan bisa memesannya.</p>
            @can('kelola-panel')
            <button type="button"
                class="btn-open-tambah-layanan inline-flex items-center gap-2 mt-4 px-4 py-2.5 bg-[#E5A919] text-[#1F3864] text-xs sm:text-sm font-bold rounded-xl hover:bg-[#c48e0f] transition-all shadow-md cursor-pointer">
                Tambah Layanan Pertama
            </button>
            @endcan
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <caption class="sr-only">Daftar layanan beserta kategori, harga jasa, estimasi, dan status</caption>
                <thead>
                    <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-200/80">
                        <th scope="col" class="py-3.5 px-6">Nama Layanan</th>
                        <th scope="col" class="py-3.5 px-6">Kategori</th>
                        <th scope="col" class="py-3.5 px-6 text-right">Harga Jasa</th>
                        <th scope="col" class="py-3.5 px-6 text-center">Estimasi</th>
                        <th scope="col" class="py-3.5 px-6 text-center">Status</th>
                        @can('kelola-panel')
                            <th scope="col" class="py-3.5 px-6 text-right">Aksi</th>
                        @endcan
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($layanan as $item)
                        <tr class="hover:bg-slate-50/60 transition-colors">
                            <td class="py-4 px-6">
                                <span class="font-bold text-[#1F3864] block">{{ $item->nama_layanan }}</span>
                                <span class="text-[11px] text-slate-400">
                                    {{ $item->total_pemakaian > 0 ? "Dipakai di {$item->total_pemakaian} pesanan" : 'Belum pernah dipesan' }}
                                </span>
                            </td>
                            <td class="py-4 px-6 text-slate-600">{{ ucfirst((string) $item->kategori) }}</td>
                            <td class="py-4 px-6 text-right font-semibold text-slate-800 whitespace-nowrap">
                                Rp {{ number_format((float) $item->harga_jasa, 0, ',', '.') }}
                            </td>
                            <td class="py-4 px-6 text-center text-slate-700 whitespace-nowrap">± {{ $item->estimasi_menit }} menit</td>
                            <td class="py-4 px-6 text-center">
                                @if ($item->aktif)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border bg-emerald-50 text-emerald-700 border-emerald-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Aktif
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border bg-slate-100 text-slate-500 border-slate-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span> Nonaktif
                                    </span>
                                @endif
                            </td>
                            @can('kelola-panel')
                                <td class="py-4 px-6">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <button type="button"
                                            class="btn-edit-layanan px-3 py-1.5 text-xs font-semibold rounded-xl bg-slate-100 text-slate-700 hover:bg-[#1F3864] hover:text-white transition-all cursor-pointer"
                                            data-nama="{{ $item->nama_layanan }}"
                                            data-kategori="{{ $item->kategori }}"
                                            data-harga="{{ (int) $item->harga_jasa }}"
                                            data-estimasi="{{ $item->estimasi_menit }}"
                                            data-aktif="{{ $item->aktif ? 1 : 0 }}"
                                            data-url="{{ route('admin.layanan.update', $item) }}">
                                            Edit
                                        </button>
                                        <button type="button"
                                            class="btn-toggle-layanan px-3 py-1.5 text-xs font-semibold rounded-xl border transition-all cursor-pointer {{ $item->aktif ? 'bg-amber-50 text-amber-800 border-amber-200 hover:bg-amber-500 hover:text-white' : 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-600 hover:text-white' }}"
                                            data-nama="{{ $item->nama_layanan }}"
                                            data-aktif="{{ $item->aktif ? 1 : 0 }}"
                                            data-url="{{ route('admin.layanan.toggle', $item) }}">
                                            {{ $item->aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                        {{-- Hapus dinonaktifkan bila sudah dipesan agar riwayat nota tetap utuh. --}}
                                        @if ($item->total_pemakaian > 0)
                                            <button type="button" disabled
                                                class="px-3 py-1.5 text-xs font-semibold rounded-xl bg-slate-100 text-slate-400 cursor-not-allowed"
                                                title="Tidak dapat dihapus: sudah dipakai di {{ $item->total_pemakaian }} pesanan. Nonaktifkan saja.">
                                                Hapus
                                            </button>
                                        @else
                                            <button type="button"
                                                class="btn-hapus-layanan px-3 py-1.5 text-xs font-semibold rounded-xl bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-600 hover:text-white transition-all cursor-pointer"
                                                data-nama="{{ $item->nama_layanan }}"
                                                data-url="{{ route('admin.layanan.destroy', $item) }}">
                                                Hapus
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            @endcan
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-navigasi-halaman :paginator="$layanan" satuan="layanan" label="Navigasi halaman layanan" />
    @endif
</section>
