<!-- Header Halaman Schedule / Slot -->
<header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">Manajemen Slot &amp; Jadwal Servis</h1>
        <p class="text-slate-500 text-sm mt-1">
            Atur kuota slot servis per jam operasional sebagai prasyarat pemesanan dari Aplikasi Mobile Customer.
        </p>
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <!-- Filter rentang waktu & status slot (dropdown ikon).
             Ditempatkan di header halaman, bukan di dalam kartu tabel,
             agar panel dropdown tidak terpotong oleh overflow kartu. -->
        @include('schedule.filter-slot')
    </div>
</header>
