<!-- ================== C. PESANAN MASUK ================== -->
<section id="pesanan-masuk" aria-labelledby="judul-pesanan" class="space-y-4">
    <header class="section-header flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <h2 id="judul-pesanan" class="text-lg font-bold text-[#1F3864] flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full bg-[#1F3864]"></span>
            Pesanan Masuk
        </h2>

        <!-- Pindah tab filter status (GET /admin/pesanan?status=...) -->
        <nav class="filter-status" aria-label="Filter status pesanan">
            <ul
                class="flex flex-wrap items-center gap-1.5 bg-white p-1 rounded-xl border border-slate-200/80 shadow-sm text-xs font-medium">
                <li>
                    <a href="/admin/pesanan?status=menunggu" aria-current="true"
                        class="px-3 py-1.5 rounded-lg bg-[#1F3864] text-white font-semibold flex items-center gap-1.5 shadow-sm">
                        Menunggu <span
                            class="bg-[#E5A919] text-[#1F3864] font-bold px-1.5 py-0.2 rounded-full text-[10px]">5</span>
                    </a>
                </li>
                <li>
                    <a href="/admin/pesanan?status=diterima"
                        class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#1F3864] hover:bg-slate-100 transition-colors">
                        Diterima
                    </a>
                </li>
                <li>
                    <a href="/admin/pesanan?status=ditolak"
                        class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#1F3864] hover:bg-slate-100 transition-colors">
                        Ditolak
                    </a>
                </li>
                <li>
                    <a href="/admin/pesanan?status=dikerjakan"
                        class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#1F3864] hover:bg-slate-100 transition-colors">
                        Dikerjakan
                    </a>
                </li>
                <li>
                    <a href="/admin/pesanan?status=selesai"
                        class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#1F3864] hover:bg-slate-100 transition-colors">
                        Selesai
                    </a>
                </li>
            </ul>
        </nav>
    </header>

    <ol class="daftar-pesanan space-y-4 list-none p-0 m-0">

        <!-- ITEM PESANAN 1 -->
        <li class="item-pesanan">
            <article
                class="bg-white rounded-2xl shadow-sm border border-slate-200/80 hover:border-slate-300 transition-all p-5 sm:p-6 space-y-5">

                <header
                    class="pesanan-head flex flex-wrap items-center justify-between gap-2 pb-4 border-b border-slate-100">
                    <div class="flex items-center gap-3">
                        <h3 class="text-base font-bold text-[#1F3864]">
                            <a href="/admin/pesanan/54"
                                class="hover:text-[#E5A919] transition-colors inline-flex items-center gap-1.5">
                                <span>PMM-20260916-001</span>
                                <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14">
                                    </path>
                                </svg>
                            </a>
                        </h3>
                        <span
                            class="badge inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200"
                            data-status-pesanan="menunggu">
                            <span class="w-1.5 h-1.5 rounded-full bg-[#E5A919]"></span>
                            Menunggu
                        </span>
                    </div>
                    <p class="text-xs text-slate-400 font-medium">
                        Diajukan <time datetime="2026-09-16T08:15:00"
                            class="text-slate-600 font-semibold">pukul 08:15</time>
                    </p>
                </header>

                <!-- Detail Rincian Pesanan -->
                <dl
                    class="detail-pesanan grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 text-sm bg-slate-50/75 p-4 rounded-xl border border-slate-100">
                    <div>
                        <dt class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Pelanggan
                        </dt>
                        <dd class="text-slate-800 font-bold mt-0.5">Budi Santoso</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Mobil</dt>
                        <dd class="text-slate-800 font-medium mt-0.5">Toyota Avanza — <span
                                class="font-bold text-[#1F3864]">N 1234 AB</span> (2018)</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Slot Servis
                        </dt>
                        <dd class="text-slate-800 font-medium mt-0.5">
                            <time datetime="2026-09-16T10:00"
                                class="inline-flex items-center gap-1 text-[#1F3864] font-semibold">
                                Hari ini, 10:00–12:00
                            </time>
                        </dd>
                    </div>
                    <div class="sm:col-span-2 lg:col-span-2">
                        <dt class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Keluhan
                            Pelanggan</dt>
                        <dd class="text-slate-700 mt-0.5 leading-relaxed">Mesin bergetar saat idling, oli
                            sudah 6000 km</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Layanan
                            Dipilih</dt>
                        <dd class="text-slate-800 font-medium mt-0.5">Ganti Oli Mesin, Servis Rem</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Estimasi
                            Biaya</dt>
                        <dd class="text-[#1F3864] font-extrabold text-base mt-0.5">Rp 270.000</dd>
                    </div>
                </dl>

                <div class="w-full pt-2">
                    <button type="button"
                        class="btn-open-modal bg-[#1F3864] hover:bg-[#152747] text-white font-semibold text-xs sm:text-sm rounded-xl transition-all duration-200 shadow-sm hover:shadow inline-flex items-center justify-center gap-2 w-full py-2.5 px-4 cursor-pointer"
                        data-id="54"
                        data-kode="PMM-20260916-001"
                        data-pelanggan="Budi Santoso"
                        data-mobil="Toyota Avanza (N 1234 AB)">
                        <svg class="w-4 h-4 text-[#E5A919]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                        </svg>
                        <span>Proses Pesanan (Terima / Tolak)</span>
                    </button>
                </div>

            </article>
        </li>

    </ol>
</section>
