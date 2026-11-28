@php
    $hariIni = \App\Support\WaktuBisnis::hariIni();
    $pdfTerlaluPanjang = \Carbon\Carbon::parse($rentang['mulai'])->startOfMonth()
        ->diffInMonths(\Carbon\Carbon::parse($rentang['selesai'])->startOfMonth())
        >= \App\Services\ReportService::RENTANG_PDF_MAKS_BULAN;
    $preset = [
        'bulan-ini' => [
            'label' => 'Bulan Ini',
            'mulai' => $hariIni->copy()->startOfMonth()->toDateString(),
            'selesai' => $hariIni->toDateString(),
        ],
        'bulan-lalu' => [
            'label' => 'Bulan Lalu',
            'mulai' => $hariIni->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            'selesai' => $hariIni->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
        ],
        '7-hari' => [
            'label' => '7 Hari Terakhir',
            'mulai' => $hariIni->copy()->subDays(6)->toDateString(),
            'selesai' => $hariIni->toDateString(),
        ],
    ];
@endphp

<section id="filter-laporan" class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
    <form method="GET" action="{{ route('admin.laporan.index') }}"
        class="flex flex-col lg:flex-row lg:items-end gap-4">
        <div class="flex flex-col gap-1.5">
            <label for="filter-mulai" class="text-xs font-bold text-slate-600 uppercase tracking-wider">
                Tanggal Mulai
            </label>
            <input type="date" id="filter-mulai" name="mulai" value="{{ $rentang['mulai'] }}"
                class="text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864]">
        </div>

        <div class="flex flex-col gap-1.5">
            <label for="filter-selesai" class="text-xs font-bold text-slate-600 uppercase tracking-wider">
                Tanggal Akhir
            </label>
            <input type="date" id="filter-selesai" name="selesai" value="{{ $rentang['selesai'] }}"
                class="text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864]">
        </div>

        <button type="submit"
            class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-[#1F3864] hover:bg-[#152747] text-white text-xs sm:text-sm font-semibold rounded-xl transition-all shadow-sm cursor-pointer">
            Terapkan
        </button>

        <div class="flex flex-wrap items-center gap-2 lg:ml-auto">
            @foreach ($preset as $item)
                @php
                    $aktif = $rentang['mulai'] === $item['mulai'] && $rentang['selesai'] === $item['selesai'];
                @endphp
                <a href="{{ route('admin.laporan.index', ['mulai' => $item['mulai'], 'selesai' => $item['selesai']]) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-semibold border transition-colors {{ $aktif ? 'bg-[#1F3864] text-white border-[#1F3864]' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100' }}">
                    {{ $item['label'] }}
                </a>
            @endforeach
        </div>

        @if ($pdfTerlaluPanjang)
            <span
                class="inline-flex items-center justify-center px-4 py-2.5 bg-slate-100 text-slate-400 text-xs sm:text-sm font-semibold rounded-xl cursor-not-allowed">
                Unduh PDF
            </span>
        @else
            <a href="{{ route('admin.laporan.pdf', ['mulai' => $rentang['mulai'], 'selesai' => $rentang['selesai']]) }}"
                class="inline-flex items-center justify-center px-4 py-2.5 border border-[#1F3864] text-[#1F3864] hover:bg-[#1F3864] hover:text-white text-xs sm:text-sm font-semibold rounded-xl transition-colors">
                Unduh PDF
            </a>
        @endif
    </form>

    @if ($pdfTerlaluPanjang)
        <p class="mt-3 text-xs text-slate-500">PDF maksimal 5 bulan. Perkecil rentang tanggal.</p>
    @endif

    @if ($errors->any())
        <ul class="mt-3 text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2 space-y-1">
            @foreach ($errors->all() as $pesan)
                <li>{{ $pesan }}</li>
            @endforeach
        </ul>
    @endif
</section>
