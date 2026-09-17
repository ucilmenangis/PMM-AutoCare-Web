<!-- Header Halaman Schedule / Slot -->
<header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">Manajemen Slot &amp; Jadwal Servis</h1>
        <p class="text-slate-500 text-sm mt-1">
            Atur kuota slot servis per jam operasional sebagai prasyarat pemesanan dari Aplikasi Mobile Customer.
        </p>
    </div>
    
    <div class="flex flex-wrap items-center gap-3">
        <!-- Date Range Picker / Filter Tanggal -->
        <form action="{{ route('admin.slot.index') }}" method="get"
            class="flex items-center gap-2 bg-slate-50 p-1.5 rounded-xl border border-slate-200 text-xs font-medium">
            <input type="date" name="dari" value="{{ $rentang['dari'] }}"
                class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#1F3864]">
            <span class="text-slate-400 font-bold">s/d</span>
            <input type="date" name="sampai" value="{{ $rentang['sampai'] }}"
                class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#1F3864]">
            <button type="submit"
                class="px-3 py-1.5 bg-[#1F3864] text-white rounded-lg font-semibold hover:bg-[#152747] transition-colors cursor-pointer">
                Filter
            </button>
        </form>

        <!-- Tombol Tambah Slot Baru -->
        <button type="button" id="btn-open-tambah-slot"
            class="inline-flex items-center gap-2 px-4 py-2.5 bg-[#E5A919] text-[#1F3864] text-xs sm:text-sm font-bold rounded-xl hover:bg-[#c48e0f] transition-all shadow-md hover:shadow-lg cursor-pointer">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path>
            </svg>
            <span>Buat Slot Baru</span>
        </button>
    </div>
</header>
