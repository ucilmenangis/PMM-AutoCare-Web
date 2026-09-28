<!-- Header Halaman Daftar Pesanan -->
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
        @if (auth()->user()?->role === \App\Models\User::ROLE_ADMIN)
            <a href="{{ route('admin.pesanan.create') }}"
                class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-[#E5A919] hover:bg-[#d49c14] text-[#1F3864] font-bold text-xs sm:text-sm rounded-xl transition-all shadow-sm whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path>
                </svg>
                Buat Pesanan
            </a>
        @endif

        {{-- Pencarian: kode pesanan / nama pelanggan / plat nomor --}}
        <form action="{{ route('admin.pesanan.index') }}" method="get"
            class="flex items-center gap-2 bg-slate-50 p-1.5 rounded-xl border border-slate-200 text-xs font-medium w-full lg:w-auto">
            @if ($status)
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            @if ($lewatDeadline)
                <input type="hidden" name="overdue" value="1">
            @endif
            <input type="search" name="q" value="{{ $pencarian }}"
                placeholder="Cari kode / pelanggan / plat nomor…"
                class="flex-1 lg:w-64 px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-700 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1F3864]">
            <button type="submit"
                class="px-3 py-2 bg-[#1F3864] text-white rounded-lg font-semibold hover:bg-[#152747] transition-colors cursor-pointer whitespace-nowrap">
                Cari
            </button>
            @if ($pencarian)
                <a href="{{ route('admin.pesanan.index', array_filter(['status' => $status])) }}"
                    class="px-3 py-2 bg-white text-slate-600 border border-slate-300 rounded-lg font-semibold hover:bg-slate-100 transition-colors whitespace-nowrap">
                    Reset
                </a>
            @endif
        </form>
        </div>
    </div>

    {{-- Tab filter status --}}
    <nav aria-label="Filter status pesanan" class="border-t border-slate-100 pt-4">
        <ul class="flex flex-wrap items-center gap-1.5 text-xs font-medium">
            <li>
                <a href="{{ route('admin.pesanan.index', array_filter(['q' => $pencarian])) }}"
                    class="px-3 py-1.5 rounded-lg transition-colors {{ empty($status) ? 'bg-[#1F3864] text-white font-semibold shadow-sm' : 'text-slate-600 hover:text-[#1F3864] hover:bg-slate-100' }}">
                    Semua
                    <span class="ml-1 font-bold">{{ array_sum($jumlahPerStatus) }}</span>
                </a>
            </li>
            @foreach ([
        'menunggu' => 'Menunggu',
        'diterima' => 'Diterima',
        'dikerjakan' => 'Dikerjakan',
        'selesai' => 'Selesai',
        'ditolak' => 'Ditolak',
        'dibatalkan' => 'Dibatalkan',
    ] as $kunci => $label)
                <li>
                    <a href="{{ route('admin.pesanan.index', array_filter(['status' => $kunci, 'q' => $pencarian])) }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg transition-colors {{ $status === $kunci ? 'bg-[#1F3864] text-white font-semibold shadow-sm' : 'text-slate-600 hover:text-[#1F3864] hover:bg-slate-100' }}">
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
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg transition-colors {{ $lewatDeadline ? 'bg-rose-600 text-white font-semibold shadow-sm' : 'text-rose-700 hover:text-white hover:bg-rose-600' }}"
                    title="Pesanan aktif yang target selesainya sudah terlewat">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 18c-.77 1.333.192 3 1.732 3z">
                        </path>
                    </svg>
                    Lewat Deadline
                    <span
                        class="{{ $lewatDeadline ? 'bg-white text-rose-700' : 'bg-rose-100 text-rose-700' }} font-bold px-1.5 rounded-full text-[10px]">
                        {{ $jumlahOverdue }}
                    </span>
                </a>
            </li>
        </ul>
    </nav>
</header>
