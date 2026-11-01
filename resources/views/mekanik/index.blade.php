<x-layout-admin title="Data Mekanik" description="Data Mekanik Bengkel PMM AutoCare"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <x-slot:info>
        <x-sidebar-info judul="Tanpa Akun Login">
            Mekanik tidak login ke sistem. Admin mencatat penugasan dan progres atas nama mereka.
        </x-sidebar-info>
    </x-slot:info>

    {{-- Header Halaman --}}
    <header
        class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">Data Mekanik Bengkel
            </h1>
            <p class="text-slate-500 text-sm mt-1">
                Mekanik tidak memiliki akun login — seluruh penugasan dan progres dicatat oleh admin
                berdasarkan laporan lisan di lokasi.
            </p>
        </div>

        {{-- Tombol Tambah Mekanik --}}
        @can('kelola-panel')
        <button type="button" id="btn-open-tambah-mekanik"
            class="inline-flex items-center gap-2 px-4 py-2.5 bg-[#E5A919] text-[#1F3864] text-xs sm:text-sm font-bold rounded-xl hover:bg-[#c48e0f] transition-all shadow-md hover:shadow-lg cursor-pointer shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path>
            </svg>
            <span>Tambah Mekanik</span>
        </button>
        @endcan
    </header>

    {{-- Ringkasan --}}
    <section aria-labelledby="judul-ringkasan-mekanik">
        <h2 id="judul-ringkasan-mekanik" class="sr-only">Ringkasan mekanik</h2>
        <ul class="grid grid-cols-1 sm:grid-cols-3 gap-4 list-none p-0 m-0">
            <li class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Mekanik</h3>
                <p class="text-2xl font-extrabold text-[#1F3864] tracking-tight mt-2">
                    {{ $ringkasan['total_mekanik'] }}
                </p>
                <span class="text-xs text-slate-500 mt-1 block">Terdaftar di bengkel</span>
            </li>
            <li class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Mekanik Aktif</h3>
                <p class="text-2xl font-extrabold text-emerald-600 tracking-tight mt-2">
                    {{ $ringkasan['aktif'] }}
                </p>
                <span class="text-xs text-slate-500 mt-1 block">Siap ditugaskan</span>
            </li>
            <li class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Sedang Bertugas</h3>
                <p class="text-2xl font-extrabold text-[#E5A919] tracking-tight mt-2">
                    {{ $ringkasan['bertugas'] }}
                </p>
                <span class="text-xs text-slate-500 mt-1 block">Mengerjakan pesanan</span>
            </li>
        </ul>
    </section>

    {{-- Daftar mekanik --}}
    <section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden"
        aria-labelledby="judul-daftar-mekanik">
        <header class="p-5 sm:p-6 border-b border-slate-100 flex flex-col gap-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 id="judul-daftar-mekanik" class="text-lg font-bold text-[#1F3864]">Daftar Mekanik</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        {{ $mekanik->count() }} dari {{ $ringkasan['total_mekanik'] }} mekanik ditampilkan
                        · ketersediaan dan keahlian spesialisasi
                    </p>
                </div>

                {{-- Pengubah tampilan: ringkasan kartu atau tabel detail --}}
                @if (! $mekanik->isEmpty())
                <div role="group" aria-label="Pilih tampilan daftar mekanik"
                    class="inline-flex items-center gap-1 rounded-xl bg-slate-100 p-1 shrink-0">
                    <button type="button" data-tampilan-mekanik="kartu" aria-pressed="true"
                        class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-all cursor-pointer bg-white text-[#1F3864] shadow-sm">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z">
                            </path>
                        </svg>
                        <span>Kartu</span>
                    </button>
                    <button type="button" data-tampilan-mekanik="tabel" aria-pressed="false"
                        class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-all cursor-pointer text-slate-500 hover:text-[#1F3864]">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M3 10h18M3 14h18M10 4v16M4 4h16a1 1 0 011 1v14a1 1 0 01-1 1H4a1 1 0 01-1-1V5a1 1 0 011-1z">
                            </path>
                        </svg>
                        <span>Tabel</span>
                    </button>
                </div>
                @endif
            </div>

            {{-- Filter daftar mekanik (server-side, tetap terbawa saat halaman dimuat ulang) --}}
            <form method="get" action="{{ route('admin.mekanik.index') }}" role="search"
                class="grid gap-2 sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_minmax(0,10rem)_minmax(0,10rem)_auto]">
                <div class="flex flex-col gap-1">
                    <label for="cari-mekanik" class="sr-only">Cari mekanik</label>
                    <input type="search" id="cari-mekanik" name="q" value="{{ $filter['q'] }}" maxlength="100"
                        placeholder="Cari nama, no. HP, atau keahlian…"
                        class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-sm text-slate-700 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1F3864]">
                </div>

                <div class="flex flex-col gap-1">
                    <label for="filter-status-mekanik" class="sr-only">Filter status mekanik</label>
                    <select id="filter-status-mekanik" name="status"
                        class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#1F3864] cursor-pointer">
                        <option value="semua" @selected($filter['status'] === 'semua')>Semua status</option>
                        <option value="aktif" @selected($filter['status'] === 'aktif')>Aktif</option>
                        <option value="nonaktif" @selected($filter['status'] === 'nonaktif')>Nonaktif</option>
                    </select>
                </div>

                <div class="flex flex-col gap-1">
                    <label for="filter-keahlian-mekanik" class="sr-only">Filter keahlian</label>
                    <select id="filter-keahlian-mekanik" name="keahlian"
                        class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#1F3864] cursor-pointer">
                        <option value="">Semua keahlian</option>
                        @foreach ($kosakataKeahlian as $keahlian)
                            <option value="{{ $keahlian }}" @selected($filter['keahlian'] === $keahlian)>
                                {{ ucfirst($keahlian) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <button type="submit"
                        class="px-4 py-2 bg-[#1F3864] text-white rounded-lg text-sm font-semibold hover:bg-[#152747] transition-colors cursor-pointer whitespace-nowrap">
                        Terapkan
                    </button>
                    @if ($adaFilter)
                        <a href="{{ route('admin.mekanik.index') }}"
                            class="px-4 py-2 bg-white text-slate-600 border border-slate-300 rounded-lg text-sm font-semibold hover:bg-slate-100 transition-colors whitespace-nowrap">
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </header>

        @if ($mekanik->isEmpty())
            <div class="py-14 px-6 text-center">
                <div
                    class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mb-3">
                    <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z">
                        </path>
                    </svg>
                </div>
                @if ($adaFilter)
                    <p class="text-sm font-bold text-slate-700">Tidak ada mekanik yang cocok dengan filter</p>
                    <p class="text-xs text-slate-500 mt-1">Ubah kata kunci atau status, lalu terapkan kembali.</p>
                    <a href="{{ route('admin.mekanik.index') }}"
                        class="inline-flex items-center gap-2 mt-4 px-4 py-2.5 bg-white text-[#1F3864] border border-slate-300 text-xs sm:text-sm font-bold rounded-xl hover:bg-slate-100 transition-all">
                        Bersihkan filter
                    </a>
                @else
                    <p class="text-sm font-bold text-slate-700">Belum ada data mekanik</p>
                    <p class="text-xs text-slate-500 mt-1">
                        Tambahkan identitas mekanik agar pesanan dari aplikasi mobile dapat ditugaskan.
                    </p>
                    @can('kelola-panel')
                    <button type="button"
                        class="btn-open-tambah-mekanik inline-flex items-center gap-2 mt-4 px-4 py-2.5 bg-[#E5A919] text-[#1F3864] text-xs sm:text-sm font-bold rounded-xl hover:bg-[#c48e0f] transition-all shadow-md cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4">
                            </path>
                        </svg>
                        <span>Tambah Mekanik Pertama</span>
                    </button>
                    @endcan
                @endif
            </div>
        @else
            {{-- ============ TAMPILAN KARTU: ringkasan cepat per mekanik ============ --}}
            <div id="tampilan-kartu-mekanik" data-tampilan-panel="kartu">
                <ul class="flex flex-col gap-4 p-4 sm:p-5 list-none m-0">
                    @foreach ($mekanik as $m)
                        @php $bertugas = $m->tugas_berjalan > 0; @endphp
                        <li
                            class="rounded-2xl border border-slate-200/80 p-5 sm:p-6 transition-colors hover:border-[#1F3864]/20 hover:bg-slate-50/60">
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div class="flex items-start gap-4 min-w-0">
                                    <div
                                        class="w-12 h-12 rounded-xl bg-[#1F3864] text-[#E5A919] flex items-center justify-center font-bold shrink-0">
                                        {{ Str::of($m->nama)->substr(0, 2)->upper() }}
                                    </div>
                                    <div class="min-w-0">
                                        <h3 class="font-bold text-[#1F3864]">{{ $m->nama }}</h3>
                                        <p class="text-xs text-slate-500 mt-0.5">
                                            Keahlian
                                            @if ($m->keahlian->isEmpty())
                                                <span class="font-semibold text-amber-600">Belum ada keahlian</span>
                                            @else
                                                <span class="font-semibold text-slate-700">
                                                    {{ $m->labelKeahlian() }}
                                                </span>
                                            @endif
                                        </p>
                                        @if ($m->no_hp)
                                            <p class="text-xs text-slate-500 mt-0.5">{{ $m->no_hp }}</p>
                                        @endif
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    {{-- Status ketersediaan --}}
                                    <span
                                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border {{ $bertugas ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200' }}">
                                        <span
                                            class="w-1.5 h-1.5 rounded-full {{ $bertugas ? 'bg-blue-500 animate-pulse' : 'bg-emerald-500' }}"></span>
                                        {{ $bertugas ? 'Bertugas' : 'Tersedia' }}
                                    </span>

                                    {{-- Status aktif/nonaktif --}}
                                    @if (! $m->aktif)
                                        <span
                                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-slate-100 text-slate-600 border-slate-200">
                                            Nonaktif
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <dl class="grid grid-cols-2 sm:grid-cols-3 gap-3 mt-4 pt-4 border-t border-slate-100 text-xs">
                                <div>
                                    <dt class="font-semibold text-slate-400 uppercase tracking-wide">Tugas Berjalan</dt>
                                    <dd class="text-slate-800 font-bold mt-0.5">{{ $m->tugas_berjalan }}</dd>
                                </div>
                                <div>
                                    <dt class="font-semibold text-slate-400 uppercase tracking-wide">Total Penugasan</dt>
                                    <dd class="text-slate-800 font-bold mt-0.5">{{ $m->total_penugasan }}</dd>
                                </div>
                                <div>
                                    <dt class="font-semibold text-slate-400 uppercase tracking-wide">Ketersediaan</dt>
                                    <dd class="text-slate-800 font-bold mt-0.5">
                                        {{ $bertugas ? 'Sedang mengerjakan' : 'Dapat ditugaskan' }}
                                    </dd>
                                </div>
                            </dl>

                            {{-- Aksi CRUD --}}
                            <div class="flex flex-wrap items-center justify-end gap-1.5 mt-4 pt-4 border-t border-slate-100">
                                @can('kelola-panel')
                                <button type="button"
                                    class="btn-edit-mekanik inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-slate-100 text-slate-700 hover:bg-[#1F3864] hover:text-white transition-all cursor-pointer"
                                    title="Edit identitas mekanik"
                                    data-nama="{{ $m->nama }}"
                                    data-keahlian="{{ $m->keahlian->pluck('keahlian')->toJson() }}"
                                    data-no-hp="{{ $m->no_hp }}"
                                    data-aktif="{{ $m->aktif ? '1' : '0' }}"
                                    data-url="{{ route('admin.mekanik.update', $m) }}">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z">
                                        </path>
                                    </svg>
                                    <span>Edit</span>
                                </button>
                                @endcan

                                @can('kelola-panel')
                                <button type="button"
                                    class="btn-toggle-mekanik inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl transition-all cursor-pointer {{ $m->aktif ? 'bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-600 hover:text-white' : 'bg-emerald-600 text-white hover:bg-emerald-700' }}"
                                    title="{{ $m->aktif ? 'Nonaktifkan mekanik' : 'Aktifkan mekanik' }}"
                                    data-nama="{{ $m->nama }}"
                                    data-aktif="{{ $m->aktif ? '1' : '0' }}"
                                    data-url="{{ route('admin.mekanik.toggle', $m) }}">
                                    @if ($m->aktif)
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636">
                                            </path>
                                        </svg>
                                        <span>Nonaktifkan</span>
                                    @else
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        <span>Aktifkan</span>
                                    @endif
                                </button>
                                @endcan

                                {{-- Hapus (soft delete). Dinonaktifkan selama masih bertugas
                                     agar aturan server juga terlihat di antarmuka. --}}
                                @can('kelola-panel')
                                @if ($bertugas)
                                    <button type="button" disabled
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-slate-100 text-slate-400 cursor-not-allowed"
                                        title="Tidak dapat dihapus: mekanik masih mengerjakan {{ $m->tugas_berjalan }} pesanan. Selesaikan atau alihkan tugasnya terlebih dahulu.">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                            </path>
                                        </svg>
                                        <span>Hapus</span>
                                    </button>
                                @else
                                    <button type="button"
                                        class="btn-hapus-mekanik inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-600 hover:text-white transition-all cursor-pointer"
                                        title="Hapus mekanik. Riwayat pengerjaannya tetap tersimpan."
                                        data-nama="{{ $m->nama }}"
                                        data-total-penugasan="{{ $m->total_penugasan }}"
                                        data-url="{{ route('admin.mekanik.destroy', $m) }}">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                            </path>
                                        </svg>
                                        <span>Hapus</span>
                                    </button>
                                @endif
                                @endcan
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- ============ TAMPILAN TABEL: detail angka, tanggal, dan aksi massal ============ --}}
            <div id="tampilan-tabel-mekanik" data-tampilan-panel="tabel" class="hidden">
                <form id="form-bulk-mekanik" method="post" action="{{ route('admin.mekanik.bulk') }}">
                    @csrf

                    @can('kelola-panel')
                    {{-- Bilah aksi massal --}}
                    <div class="flex flex-wrap items-center justify-between gap-3 px-4 sm:px-6 py-3 bg-slate-50/80 border-b border-slate-100">
                        <p class="text-xs text-slate-600 font-semibold">
                            <span id="jumlah-dipilih-mekanik">0</span> mekanik dipilih
                        </p>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <button type="button" data-aksi-bulk="aktif" disabled
                                class="btn-bulk-mekanik inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-600 hover:text-white transition-all cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-emerald-50 disabled:hover:text-emerald-700">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                                <span>Aktifkan</span>
                            </button>
                            <button type="button" data-aksi-bulk="nonaktif" disabled
                                class="btn-bulk-mekanik inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-600 hover:text-white transition-all cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-amber-50 disabled:hover:text-amber-700">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636">
                                    </path>
                                </svg>
                                <span>Nonaktifkan</span>
                            </button>
                            <button type="button" data-aksi-bulk="hapus" disabled
                                class="btn-bulk-mekanik inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-600 hover:text-white transition-all cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-rose-50 disabled:hover:text-rose-700">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                    </path>
                                </svg>
                                <span>Hapus</span>
                            </button>
                        </div>
                    </div>
                    @endcan

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm">
                            <caption class="sr-only">
                                Daftar mekanik dengan jumlah tugas, tanggal input, dan status keaktifan
                            </caption>
                            <thead>
                                <tr
                                    class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-200/80">
                                    @can('kelola-panel')
                                    <th scope="col" class="py-3.5 pl-4 sm:pl-6 pr-2 w-10">
                                        <label class="inline-flex items-center cursor-pointer">
                                            <span class="sr-only">Pilih semua mekanik</span>
                                            <input type="checkbox" id="cek-semua-mekanik"
                                                class="w-4 h-4 rounded border-slate-300 text-[#1F3864] focus:ring-[#1F3864] cursor-pointer">
                                        </label>
                                    </th>
                                    @endcan
                                    <th scope="col" class="py-3.5 px-3">Mekanik</th>
                                    <th scope="col" class="py-3.5 px-3">Keahlian</th>
                                    <th scope="col" class="py-3.5 px-3">Status</th>
                                    <th scope="col" class="py-3.5 px-3 text-center">Tugas Berjalan</th>
                                    <th scope="col" class="py-3.5 px-3 text-center">Total Penugasan</th>
                                    <th scope="col" class="py-3.5 px-3 whitespace-nowrap">Tanggal Input</th>
                                    <th scope="col" class="py-3.5 pl-3 pr-4 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($mekanik as $m)
                                    @php $bertugas = $m->tugas_berjalan > 0; @endphp
                                    <tr class="hover:bg-slate-50/60 transition-colors">
                                        @can('kelola-panel')
                                        <td class="py-4 pl-4 sm:pl-6 pr-2">
                                            <label class="inline-flex items-center cursor-pointer">
                                                <span class="sr-only">Pilih {{ $m->nama }}</span>
                                                <input type="checkbox" name="ids[]" value="{{ $m->id_mekanik }}"
                                                    class="cek-baris-mekanik w-4 h-4 rounded border-slate-300 text-[#1F3864] focus:ring-[#1F3864] cursor-pointer">
                                            </label>
                                        </td>
                                        @endcan
                                        <td class="py-4 px-3">
                                            <div class="flex items-center gap-3 min-w-0">
                                                <div
                                                    class="w-10 h-10 rounded-xl bg-[#1F3864] text-[#E5A919] flex items-center justify-center font-bold text-xs shrink-0">
                                                    {{ Str::of($m->nama)->substr(0, 2)->upper() }}
                                                </div>
                                                <div class="min-w-0">
                                                    <p class="font-bold text-[#1F3864] whitespace-nowrap">{{ $m->nama }}</p>
                                                    <p class="text-xs text-slate-500">{{ $m->no_hp ?: 'Tanpa no. HP' }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-4 px-3 text-slate-700">
                                            @if ($m->keahlian->isEmpty())
                                                <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                                    Belum ada keahlian
                                                </span>
                                            @else
                                                <span class="block max-w-40 truncate" title="{{ $m->labelKeahlian() }}">
                                                    {{ $m->labelKeahlian() }}
                                                </span>
                                            @endif
                                        </td>
                                        <td class="py-4 px-3">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span
                                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border {{ $bertugas ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200' }}">
                                                    <span
                                                        class="w-1.5 h-1.5 rounded-full {{ $bertugas ? 'bg-blue-500 animate-pulse' : 'bg-emerald-500' }}"></span>
                                                    {{ $bertugas ? 'Bertugas' : 'Tersedia' }}
                                                </span>
                                                @if (! $m->aktif)
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border bg-slate-100 text-slate-600 border-slate-200">
                                                        Nonaktif
                                                    </span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="py-4 px-3 text-center font-bold text-slate-800">{{ $m->tugas_berjalan }}</td>
                                        <td class="py-4 px-3 text-center text-slate-600">{{ $m->total_penugasan }}</td>
                                        <td class="py-4 px-3 text-xs text-slate-500 whitespace-nowrap">
                                            <time datetime="{{ $m->created_at?->toIso8601String() }}" class="block font-semibold text-slate-700">
                                                {{ $m->created_at?->translatedFormat('d M Y') }}
                                            </time>
                                            <span class="text-[11px] text-slate-400">
                                                diperbarui {{ $m->updated_at?->translatedFormat('d M Y') }}
                                            </span>
                                        </td>
                                        <td class="py-4 pl-3 pr-4">
                                            <div class="flex items-center justify-end gap-1.5">
                                                @can('kelola-panel')
                                                <button type="button"
                                                    class="btn-edit-mekanik inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold rounded-xl bg-slate-100 text-slate-700 hover:bg-[#1F3864] hover:text-white transition-all cursor-pointer"
                                                    title="Edit identitas mekanik"
                                                    data-nama="{{ $m->nama }}"
                                                    data-keahlian="{{ $m->keahlian->pluck('keahlian')->toJson() }}"
                                                    data-no-hp="{{ $m->no_hp }}"
                                                    data-aktif="{{ $m->aktif ? '1' : '0' }}"
                                                    data-url="{{ route('admin.mekanik.update', $m) }}">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z">
                                                        </path>
                                                    </svg>
                                                    <span>Edit</span>
                                                </button>

                                                <button type="button"
                                                    class="btn-toggle-mekanik inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold rounded-xl transition-all cursor-pointer {{ $m->aktif ? 'bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-600 hover:text-white' : 'bg-emerald-600 text-white hover:bg-emerald-700' }}"
                                                    title="{{ $m->aktif ? 'Nonaktifkan mekanik' : 'Aktifkan mekanik' }}"
                                                    data-nama="{{ $m->nama }}"
                                                    data-aktif="{{ $m->aktif ? '1' : '0' }}"
                                                    data-url="{{ route('admin.mekanik.toggle', $m) }}">
                                                    <span>{{ $m->aktif ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                                </button>

                                                @if ($bertugas)
                                                    <button type="button" disabled
                                                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold rounded-xl bg-slate-100 text-slate-400 cursor-not-allowed"
                                                        title="Tidak dapat dihapus: mekanik masih mengerjakan {{ $m->tugas_berjalan }} pesanan. Selesaikan atau alihkan tugasnya terlebih dahulu.">
                                                        <span>Hapus</span>
                                                    </button>
                                                @else
                                                    <button type="button"
                                                        class="btn-hapus-mekanik inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold rounded-xl bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-600 hover:text-white transition-all cursor-pointer"
                                                        title="Hapus mekanik. Riwayat pengerjaannya tetap tersimpan."
                                                        data-nama="{{ $m->nama }}"
                                                        data-total-penugasan="{{ $m->total_penugasan }}"
                                                        data-url="{{ route('admin.mekanik.destroy', $m) }}">
                                                        <span>Hapus</span>
                                                    </button>
                                                @endif
                                                @endcan
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </form>
            </div>
        @endif
    </section>

    <x-slot:modal>
        @include('mekanik.modal-tambah-mekanik')
        @include('mekanik.modal-edit-mekanik')
    </x-slot:modal>

</x-layout-admin>
