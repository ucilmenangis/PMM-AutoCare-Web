{{-- Satu sumber data, dua presentasi: kartu bertumpuk di bawah md, tabel penuh di md ke atas.
     Kelas `max-md:*` mengubah elemen tabel tanpa menduplikasi perulangan. --}}
@php
    // Kolom Aksi hanya dicetak bila peran memang boleh mengelola, agar pembaca
    // (pemilik) tidak melihat kolom kosong.
    $bolehKelola = auth()->user()->can('kelola-panel');
    $totalMobil = $pelanggan->getCollection()->sum(fn ($p) => $p->mobil->count());
@endphp

<section id="tabel-pelanggan" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden"
    aria-labelledby="judul-tabel-pelanggan">
    <header
        class="p-5 sm:p-6 border-b border-slate-100 flex flex-col lg:flex-row lg:items-end justify-between gap-3">
        <div>
            <h2 id="judul-tabel-pelanggan" class="text-lg font-bold text-[#1F3864]">Daftar Pelanggan</h2>
            <p class="text-xs text-slate-500 mt-0.5">
                @if ($pencarian && $pelanggan->total() === 0)
                    Tidak ada pelanggan yang cocok dengan "<strong>{{ $pencarian }}</strong>".
                @elseif ($pencarian)
                    Hasil pencarian "<strong>{{ $pencarian }}</strong>": {{ $pelanggan->total() }} pelanggan,
                    {{ $totalMobil }} kendaraan di halaman ini, urut nama A–Z.
                @else
                    {{ $pelanggan->total() }} pelanggan terdaftar,
                    {{ $totalMobil }} kendaraan di halaman ini, urut nama A–Z.
                @endif
            </p>
        </div>

        <form method="get" action="{{ route('admin.pelanggan.index') }}" class="flex items-center gap-2 text-sm"
            role="search">
            <label for="cari-pelanggan" class="sr-only">Cari pelanggan</label>
            <input type="search" id="cari-pelanggan" name="q" value="{{ $pencarian }}" maxlength="100"
                placeholder="Cari nama, HP, email, atau plat…"
                class="w-full sm:w-auto sm:min-w-72 lg:w-80 px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-700 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1F3864]">
            <button type="submit"
                class="px-3 py-2 bg-[#1F3864] text-white rounded-lg font-semibold hover:bg-[#152747] transition-colors cursor-pointer whitespace-nowrap">
                Cari
            </button>
            @if ($pencarian)
                <a href="{{ route('admin.pelanggan.index') }}"
                    class="px-3 py-2 bg-white text-slate-600 border border-slate-300 rounded-lg font-semibold hover:bg-slate-100 transition-colors whitespace-nowrap">
                    Reset
                </a>
            @endif
        </form>
    </header>

    @if ($pelanggan->isEmpty() && $pencarian)
        <div class="py-14 px-6 text-center">
            <p class="text-sm font-bold text-slate-700">Pelanggan "{{ $pencarian }}" tidak ditemukan</p>
            <p class="text-xs text-slate-500 mt-1">Periksa ejaan atau gunakan kata kunci lain.</p>
            <a href="{{ route('admin.pelanggan.index') }}"
                class="inline-flex items-center gap-1.5 mt-4 px-4 py-2.5 rounded-xl bg-white text-[#1F3864] border border-slate-300 text-xs sm:text-sm font-semibold hover:bg-slate-100 transition-colors">
                Tampilkan semua pelanggan
            </a>
        </div>
    @elseif ($pelanggan->isEmpty())
        <div class="py-14 px-6 text-center">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mb-3">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 20h5v-2a4 4 0 00-8 0v2M7 10a4 4 0 100-8 4 4 0 000 8zm10 0a4 4 0 10-8 0m8 0a4 4 0 018 0v2H7m0 0a4 4 0 00-4 4v2h12">
                    </path>
                </svg>
            </div>
            <p class="text-sm font-bold text-slate-700">Belum ada pelanggan terdaftar</p>
            <p class="text-xs text-slate-500 mt-1">
                Akun dibuat sendiri lewat aplikasi, jadi tidak ada tombol tambah.
            </p>
        </div>
    @else
        <div class="md:overflow-x-auto max-md:bg-slate-50/60 max-md:p-4">
            <table class="tabel-pelanggan w-full text-left border-collapse text-sm md:min-w-[860px] max-md:block">
                <caption class="sr-only">Daftar pelanggan beserta kendaraan yang mereka daftarkan dari aplikasi</caption>
                <thead class="max-md:hidden">
                    <tr
                        class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-200/80">
                        <th scope="col" class="py-3.5 px-5 w-[30%] min-w-[220px]">Pelanggan</th>
                        <th scope="col" class="py-3.5 px-5 w-[52%] min-w-[330px]">Kendaraan</th>
                        @if ($bolehKelola)
                            <th scope="col" class="py-3.5 px-5 text-right">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 max-md:block max-md:divide-y-0 max-md:space-y-3">
                    @foreach ($pelanggan as $p)
                        <tr
                            class="align-top hover:bg-slate-50/60 transition-colors max-md:block max-md:bg-white max-md:rounded-2xl max-md:border max-md:border-slate-200/80 max-md:shadow-sm max-md:p-4 max-md:hover:bg-white">
                            <td
                                class="py-4 px-5 max-md:flex max-md:items-start max-md:justify-between max-md:gap-3 max-md:px-0 max-md:py-2">
                                <span
                                    class="hidden max-md:inline text-[11px] font-bold uppercase tracking-wider text-slate-400 shrink-0 pt-0.5">Pelanggan</span>
                                <div class="flex flex-col gap-0.5 max-md:items-end max-md:text-right max-md:min-w-0">
                                    <span class="font-bold text-[#1F3864]">{{ $p->nama }}</span>
                                    <span class="text-xs text-slate-500">{{ $p->user?->email }}</span>
                                    <span class="text-xs text-slate-500 font-mono whitespace-nowrap">{{ $p->no_hp }}</span>
                                    @if ($batasBlokir = $p->diblokirSampai())
                                        <span class="text-xs text-rose-700">Diblokir sampai {{ \App\Support\WaktuBisnis::tampil($batasBlokir)->format('d M Y') }}</span>
                                    @elseif ($p->tidakDatang30Hari() >= 2)
                                        <span class="text-xs text-amber-700">{{ $p->tidakDatang30Hari() }}x tidak datang</span>
                                    @endif
                                </div>
                            </td>

                            <td
                                class="py-4 px-5 max-md:flex max-md:flex-col max-md:items-stretch max-md:gap-1.5 max-md:px-0 max-md:py-2">
                                <span
                                    class="hidden max-md:inline text-[11px] font-bold uppercase tracking-wider text-slate-400">Kendaraan</span>
                                @if ($p->mobil->isEmpty())
                                    <span class="text-xs text-slate-400 italic">Belum punya mobil terdaftar</span>
                                @else
                                    <ul class="flex flex-wrap gap-2 max-md:min-w-0">
                                        @foreach ($p->mobil as $m)
                                            <li
                                                class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 py-1.5 pl-3 pr-1.5 max-md:w-full max-md:justify-between">
                                                <span class="flex flex-col leading-tight">
                                                    <span class="font-bold text-slate-800 whitespace-nowrap">{{ $m->plat_nomor }}</span>
                                                    <span class="text-[11px] text-slate-500 whitespace-nowrap">{{ trim($m->merk.' '.$m->tipe) }}</span>
                                                </span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>

                            @can('kelola-panel')
                                <td
                                    class="py-4 px-5 text-right max-md:flex max-md:items-center max-md:justify-between max-md:gap-3 max-md:px-0 max-md:py-2">
                                    <span
                                        class="hidden max-md:inline text-[11px] font-bold uppercase tracking-wider text-slate-400 shrink-0">Aksi</span>
                                    <div class="inline-flex items-center gap-2">
                                        @if ($p->diblokirSampai())
                                            <button type="button" class="btn-buka-blokir rounded-xl border px-3 py-1.5 text-xs font-semibold"
                                                data-url="{{ route('admin.pelanggan.buka-blokir', $p) }}" data-kode="{{ $p->nama }}">Buka Blokir</button>
                                        @endif
                                        <button type="button"
                                            class="btn-edit-pelanggan inline-flex items-center rounded-xl bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-[#1F3864] hover:text-white transition-all cursor-pointer whitespace-nowrap"
                                            data-url="{{ route('admin.pelanggan.update', $p) }}"
                                            data-nama="{{ $p->nama }}"
                                            data-email="{{ $p->user?->email }}"
                                            data-no-hp="{{ $p->no_hp }}"
                                            data-alamat="{{ $p->alamat }}">
                                            Ubah
                                        </button>
                                        @if ($p->pesanan_count > 0)
                                            <button type="button" disabled
                                                title="Sudah punya {{ $p->pesanan_count }} riwayat pesanan"
                                                class="inline-flex items-center rounded-xl bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-400 cursor-not-allowed whitespace-nowrap">
                                                Hapus
                                            </button>
                                        @else
                                            <button type="button"
                                                class="btn-hapus-pelanggan inline-flex items-center rounded-xl bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-600 hover:text-white transition-all cursor-pointer whitespace-nowrap"
                                                data-url="{{ route('admin.pelanggan.destroy', $p) }}"
                                                data-nama="{{ $p->nama }}"
                                                data-jumlah-mobil="{{ $p->mobil->count() }}">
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

        <x-navigasi-halaman :paginator="$pelanggan" satuan="pelanggan" label="Navigasi halaman pelanggan" />
    @endif
</section>
