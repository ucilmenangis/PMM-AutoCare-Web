<!-- ================== D. PENUGASAN / STATUS MEKANIK ================== -->
<section id="penugasan-mekanik" aria-labelledby="judul-mekanik"
    class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-5 sm:p-6 space-y-4">
    <header class="section-header flex items-center justify-between border-b border-slate-100 pb-4">
        <div>
            <h2 id="judul-mekanik" class="text-lg font-bold text-[#1F3864]">Daftar Mekanik</h2>
            <p class="text-xs text-slate-500 mt-0.5">Ketersediaan dan keahlian spesialisasi mekanik bengkel
            </p>
        </div>
        <a href="/admin/mekanik"
            class="text-xs font-semibold text-[#1F3864] hover:text-[#E5A919] inline-flex items-center gap-1 transition-colors">
            Kelola Mekanik
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7">
                </path>
            </svg>
        </a>
    </header>

    <!-- Status mekanik: tersedia / bertugas (tabel mekanik, relasi penugasan) -->
    <ul class="daftar-mekanik grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 list-none p-0 m-0">

        <li
            class="item-mekanik bg-slate-50/75 rounded-xl p-4 border border-slate-200/70 hover:border-[#1F3864]/30 transition-all flex flex-col justify-between gap-3">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h3 class="font-bold text-sm text-[#1F3864]">Andi Wijaya</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Spesialis: <span
                            class="font-medium text-slate-700">Mesin</span></p>
                </div>
                <div
                    class="w-8 h-8 rounded-lg bg-[#1F3864]/10 text-[#1F3864] flex items-center justify-center font-bold text-xs">
                    AW
                </div>
            </div>
            <div class="pt-2 border-t border-slate-200/50 flex items-center justify-between">
                <span class="text-[11px] text-slate-500">Status Pengerjaan:</span>
                <span
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-200"
                    data-status-mekanik="bertugas">
                    <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                    Bertugas
                </span>
            </div>
        </li>

        <li
            class="item-mekanik bg-slate-50/75 rounded-xl p-4 border border-slate-200/70 hover:border-emerald-500/30 transition-all flex flex-col justify-between gap-3">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h3 class="font-bold text-sm text-[#1F3864]">Budi Hartono</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Spesialis: <span
                            class="font-medium text-slate-700">Kelistrikan</span></p>
                </div>
                <div
                    class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold text-xs">
                    BH
                </div>
            </div>
            <div class="pt-2 border-t border-slate-200/50 flex items-center justify-between">
                <span class="text-[11px] text-slate-500">Status Pengerjaan:</span>
                <span
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200"
                    data-status-mekanik="tersedia">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                    Tersedia
                </span>
            </div>
        </li>

        <li
            class="item-mekanik bg-slate-50/75 rounded-xl p-4 border border-slate-200/70 hover:border-[#1F3864]/30 transition-all flex flex-col justify-between gap-3">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h3 class="font-bold text-sm text-[#1F3864]">Citra Lestari</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Spesialis: <span
                            class="font-medium text-slate-700">AC &amp; Kelistrikan</span></p>
                </div>
                <div
                    class="w-8 h-8 rounded-lg bg-[#1F3864]/10 text-[#1F3864] flex items-center justify-center font-bold text-xs">
                    CL
                </div>
            </div>
            <div class="pt-2 border-t border-slate-200/50 flex items-center justify-between">
                <span class="text-[11px] text-slate-500">Status Pengerjaan:</span>
                <span
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-200"
                    data-status-mekanik="bertugas">
                    <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                    Bertugas
                </span>
            </div>
        </li>

    </ul>
</section>
