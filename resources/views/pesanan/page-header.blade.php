<header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 space-y-5">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">
                Manajemen Pesanan Servis
            </h1>
            <p class="text-slate-500 text-sm mt-1">
                Verifikasi pesanan dari aplikasi mobile, pantau pengerjaan, dan selesaikan servis.
            </p>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center gap-2 w-full lg:w-auto">
        @can('kelola-panel')
            <a href="{{ route('admin.pesanan.create') }}"
                class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-[#E5A919] hover:bg-[#d49c14] text-[#1F3864] font-bold text-xs sm:text-sm rounded-xl transition-all shadow-sm whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path>
                </svg>
                Buat Pesanan
            </a>
        @endcan

        </div>
    </div>

    <nav aria-label="Filter status pesanan" class="border-t border-slate-100 pt-4">
        <ul class="flex flex-wrap items-center gap-1.5 text-xs font-medium">
            <li>
                <a href="{{ route('admin.pesanan.index', array_filter(['q' => $pencarian])) }}"
                    @if (empty($status) && ! $lewatDeadline) aria-current="page" @endif
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-[#1F3864]
                        {{ empty($status) && ! $lewatDeadline
                            ? 'bg-[#1F3864] border-[#1F3864] text-white font-semibold shadow-sm'
                            : 'bg-white border-slate-300 text-slate-600 shadow-sm hover:border-[#1F3864]/40 hover:bg-slate-50 hover:text-[#1F3864]' }}">
                    Semua
                    <span
                        class="{{ empty($status) && ! $lewatDeadline ? 'bg-[#E5A919] text-[#1F3864]' : 'bg-slate-100 text-slate-600' }} font-bold px-1.5 rounded-full text-[10px]">
                        {{ array_sum($jumlahPerStatus) }}
                    </span>
                </a>
            </li>
            @foreach ([
        'menunggu' => 'Menunggu',
        'diterima' => 'Diterima',
        'dikerjakan' => 'Dikerjakan',
        'siap_dicek' => 'Siap Dicek',
        'selesai' => 'Selesai',
        'ditolak' => 'Ditolak',
        'dibatalkan' => 'Dibatalkan',
    ] as $kunci => $label)
                <li>
                    <a href="{{ route('admin.pesanan.index', array_filter(['status' => $kunci, 'q' => $pencarian])) }}"
                        @if ($status === $kunci) aria-current="page" @endif
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-[#1F3864]
                            {{ $status === $kunci
                                ? 'bg-[#1F3864] border-[#1F3864] text-white font-semibold shadow-sm'
                                : 'bg-white border-slate-300 text-slate-600 shadow-sm hover:border-[#1F3864]/40 hover:bg-slate-50 hover:text-[#1F3864]' }}">
                        {{ $label }}
                        <span
                            class="{{ $status === $kunci ? 'bg-[#E5A919] text-[#1F3864]' : 'bg-slate-200 text-slate-600' }} font-bold px-1.5 rounded-full text-[10px]">
                            {{ $jumlahPerStatus[$kunci] ?? 0 }}
                        </span>
                    </a>
                </li>
            @endforeach

            {{-- Filter khusus: pesanan non-terminal yang deadline-nya terlewat (PRD § 4.4) --}}
            <li class="ml-1 pl-1.5 border-l border-slate-200">
                <a href="{{ route('admin.pesanan.index', array_filter(['overdue' => 1, 'q' => $pencarian])) }}"
                    @if ($lewatDeadline) aria-current="page" @endif
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-600
                        {{ $lewatDeadline
                            ? 'bg-rose-600 border-rose-600 text-white font-semibold shadow-sm'
                            : 'bg-rose-50 border-rose-200 text-rose-700 shadow-sm hover:border-rose-600 hover:bg-rose-600 hover:text-white' }}"
                    title="Pesanan aktif yang target selesainya sudah terlewat">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 18c-.77 1.333.192 3 1.732 3z">
                        </path>
                    </svg>
                    Lewat Deadline
                    <span
                        class="{{ $lewatDeadline ? 'bg-white text-rose-700' : 'bg-rose-200 text-rose-800' }} font-bold px-1.5 rounded-full text-[10px]">
                        {{ $jumlahOverdue }}
                    </span>
                </a>
            </li>
        </ul>
    </nav>
</header>
