<!-- Header Halaman Schedule / Slot -->
<header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">Manajemen Slot &amp; Jadwal Servis</h1>
        <p class="text-slate-500 text-sm mt-1">
            Atur kuota slot servis per jam operasional sebagai prasyarat pemesanan dari Aplikasi Mobile Customer.
        </p>
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <!-- Tombol Tambah Slot Baru -->
        @can('kelola-panel')
        <button type="button" id="btn-open-tambah-slot"
            class="inline-flex items-center gap-2 px-4 py-2.5 bg-[#E5A919] text-[#1F3864] text-xs sm:text-sm font-bold rounded-xl hover:bg-[#c48e0f] transition-all shadow-md hover:shadow-lg cursor-pointer">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path>
            </svg>
            <span>Buat Slot Baru</span>
        </button>
        @endcan
    </div>
</header>
