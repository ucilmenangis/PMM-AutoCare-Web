<!-- ============================================================
     HEADER / BAR ATAS
     Mobile  : tombol menu (drawer) + logo + cari + menu akun
     Desktop : logo + pencarian global + info & menu pengguna
============================================================ -->
<header id="app-header"
    class="sticky top-0 z-30 bg-[#1F3864] text-white shadow-md border-b border-[#152747]">
    <div class="px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16 gap-2 sm:gap-4">

            <!-- Tombol Menu (khusus mobile, membuka drawer sidebar) -->
            <button type="button" id="btn-buka-sidebar" aria-controls="sidebar" aria-expanded="false"
                aria-label="Buka menu navigasi"
                class="lg:hidden shrink-0 inline-flex items-center justify-center w-10 h-10 rounded-xl text-slate-200 hover:text-white hover:bg-white/10 transition-colors cursor-pointer">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16">
                    </path>
                </svg>
            </button>

            <!-- Brand / Logo Bengkel -->
            <a class="brand flex items-center gap-2 sm:gap-3 group focus:outline-none focus:ring-2 focus:ring-[#E5A919] rounded-lg p-1 shrink-0"
                href="/admin/dashboard" aria-label="Kembali ke Dashboard PMM AutoCare">
                {{-- Logo resmi. Latar putih dibuat agar logo tetap terbaca di
                     atas header biru tua, karena gambar aslinya berlatar putih. --}}
                <img src="{{ asset('assets/image/logo-pmm-autocare.png') }}" alt="Logo PMM AutoCare" width="40"
                    height="40"
                    class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-white object-contain p-0.5 shadow-lg group-hover:scale-105 transition-transform duration-200">
                <div class="flex flex-col">
                    <span
                        class="font-extrabold text-base sm:text-lg leading-tight tracking-tight text-white flex items-center gap-1.5">
                        PMM <span class="text-[#E5A919] font-medium">AutoCare</span>
                    </span>
                    <span class="text-[11px] text-slate-300 font-normal tracking-wide hidden sm:inline">Sistem
                        Servis Bengkel</span>
                </div>
            </a>

            <!-- Pencarian Global (desktop): Pesanan / Pelanggan / Plat Nomor -->
            <form id="pencarian-global" role="search" action="/admin/pesanan" method="get"
                class="flex-1 max-w-md hidden md:block">
                <label class="sr-only" for="cari-pesanan">Cari pesanan, pelanggan, atau plat nomor</label>
                <div class="relative">
                    <div
                        class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                        </svg>
                    </div>
                    <input type="search" id="cari-pesanan" name="q"
                        placeholder="Cari pesanan / pelanggan / plat nomor…"
                        autocomplete="off" role="combobox" aria-autocomplete="list" aria-haspopup="listbox"
                        aria-expanded="false" aria-controls="hasil-pencarian-global"
                        class="w-full pl-10 pr-4 py-2 bg-white/10 text-white placeholder-slate-300 text-sm rounded-xl border border-white/15 focus:outline-none focus:ring-2 focus:ring-[#E5A919] focus:bg-white focus:text-slate-900 transition-all duration-200">
                    <ul id="hasil-pencarian-global" role="listbox" aria-label="Hasil pencarian pesanan" hidden
                        class="absolute inset-x-0 top-full z-50 mt-2 max-h-80 overflow-y-auto rounded-xl border border-slate-200 bg-white text-slate-800 shadow-2xl"></ul>
                </div>
            </form>

            <!-- Menu Pengguna / Profil Admin -->
            <div id="user-menu" class="flex items-center gap-2 sm:gap-4">
                <div class="hidden md:flex flex-col text-right">
                    <span class="text-xs text-slate-300 font-medium">Selamat Datang,</span>
                    <p class="profile-info text-sm font-semibold text-white">
                        {{ ucfirst(auth()->user()->role) }}
                        <strong class="text-[#E5A919] font-semibold">{{ auth()->user()->name }}</strong>
                    </p>
                </div>

                <!-- Tombol Cari (khusus mobile): membuka bar pencarian -->
                <button type="button" id="btn-buka-cari" aria-controls="pencarian-global-mobile"
                    aria-expanded="false" aria-label="Buka pencarian"
                    class="md:hidden shrink-0 inline-flex items-center justify-center w-10 h-10 rounded-xl text-slate-200 hover:text-white hover:bg-white/10 transition-colors cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </button>

                <!-- Menu Akun (dropdown: Profil + Keluar) -->
                <div class="relative" data-akun-menu>
                    <button type="button" data-akun-toggle aria-expanded="false" aria-controls="panel-akun"
                        aria-label="Menu akun admin"
                        class="flex items-center gap-2 rounded-xl p-0.5 pr-2 text-slate-200 hover:text-white hover:bg-white/10 transition-colors cursor-pointer">
                        <span
                            class="w-9 h-9 rounded-xl bg-white/15 border border-white/20 flex items-center justify-center text-sm font-bold text-white shadow-inner shrink-0">
                            {{ Str::of(auth()->user()->name)->substr(0, 1)->upper() }}
                        </span>
                        <svg data-akun-chevron class="w-3.5 h-3.5 transition-transform duration-200" fill="none"
                            stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7">
                            </path>
                        </svg>
                    </button>

                    <div id="panel-akun" data-akun-panel hidden
                        class="absolute right-0 mt-2 w-56 bg-white rounded-2xl shadow-xl border border-slate-200/80 overflow-hidden z-50 text-left">
                        <div class="px-4 py-3 border-b border-slate-100">
                            <p class="text-sm font-bold text-[#1F3864] truncate">{{ auth()->user()->name }}</p>
                            <p class="text-xs text-slate-500 truncate">{{ auth()->user()->email }}</p>
                            <span
                                class="inline-block mt-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#E5A919] text-[#1F3864]">
                                {{ ucfirst(auth()->user()->role) }} Bengkel
                            </span>
                        </div>

                        <ul class="p-1.5 space-y-0.5 text-sm">
                            <li>
                                <a href="{{ route('admin.profil.show') }}"
                                    class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-slate-700 font-medium hover:bg-slate-100 hover:text-[#1F3864] transition-colors">
                                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                    </svg>
                                    Profil Saya
                                </a>
                            </li>
                            <li>
                                <form action="{{ route('admin.logout') }}" method="post"
                                    class="border-t border-slate-100 mt-1 pt-1">
                                    @csrf
                                    <button type="submit"
                                        class="w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-rose-700 font-semibold hover:bg-rose-50 transition-colors cursor-pointer">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1">
                                            </path>
                                        </svg>
                                        Keluar
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- Bar pencarian mobile — tersembunyi sampai tombol cari ditekan -->
    <div id="pencarian-global-mobile" hidden class="md:hidden border-t border-white/15 bg-[#152747]">
        <form role="search" action="/admin/pesanan" method="get" class="px-4 py-3">
            <label class="sr-only" for="cari-pesanan-mobile">Cari pesanan, pelanggan, atau plat nomor</label>
            <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </div>
                <input type="search" id="cari-pesanan-mobile" name="q" autocomplete="off"
                    placeholder="Cari pesanan / pelanggan / plat nomor…"
                    class="w-full pl-10 pr-4 py-2.5 bg-white/10 text-white placeholder-slate-300 text-sm rounded-xl border border-white/15 focus:outline-none focus:ring-2 focus:ring-[#E5A919] focus:bg-white focus:text-slate-900 transition-all duration-200">
            </div>
        </form>
    </div>
</header>
