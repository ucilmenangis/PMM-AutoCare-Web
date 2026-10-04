{{-- ================== FILTER TABEL SLOT (DROPDOWN) ==================
     Satu tombol ikon corong yang membuka panel berisi:
       1. Rentang waktu — preset cepat atau pilih rentang manual.
       2. Status slot — Semua / Dibuka / Penuh / Ditutup.
     Dikirim via GET agar hasil filter bisa di-bookmark & dibagikan.
--}}

@php
    $adaFilter = $preset !== null || $statusFilter !== null;

    $urlStatus = fn (?string $kunci) => route('admin.slot.index', array_filter([
        'preset' => $preset ?: null,
        'dari' => $preset ? null : $rentang['dari'],
        'sampai' => $preset ? null : $rentang['sampai'],
        'status' => $kunci,
    ]));

    $kelasOpsiAktif = 'bg-[#1F3864] text-white border-[#1F3864]';
    $kelasOpsiDiam = 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50';
@endphp

<div class="relative" data-filter-panel>
    {{-- Tombol pemicu: ikon corong + label + penanda filter aktif --}}
    <button type="button" data-filter-toggle aria-expanded="false" aria-controls="panel-filter-slot"
        class="inline-flex items-center gap-2 px-4 py-2.5 text-xs sm:text-sm font-semibold rounded-xl border transition-all cursor-pointer
            {{ $adaFilter
                ? 'bg-[#1F3864] text-white border-[#1F3864] shadow-sm'
                : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-50' }}">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z">
            </path>
        </svg>
        <span>Filter</span>

        @if ($adaFilter)
            <span class="inline-flex items-center justify-center min-w-5 h-5 px-1 text-[10px] font-bold rounded-full bg-[#E5A919] text-[#1F3864]">
                {{ ($preset ? 1 : 0) + ($statusFilter ? 1 : 0) }}
            </span>
        @endif

        <svg data-filter-chevron class="w-3.5 h-3.5 transition-transform duration-200" fill="none"
            stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"></path>
        </svg>
    </button>

    {{-- Panel filter --}}
    <div id="panel-filter-slot" data-filter-menu hidden
        class="absolute right-0 mt-2 z-20 w-80 max-w-[calc(100vw-2rem)] bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden">

        {{-- Preset rentang waktu --}}
        <div class="p-4 border-b border-slate-100">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2.5">Rentang Waktu</p>
            <div class="grid grid-cols-2 gap-2">
                @foreach ($presetTersedia as $kunci => $label)
                    <a href="{{ route('admin.slot.index', array_filter(['preset' => $kunci, 'status' => $statusFilter])) }}"
                        class="inline-flex items-center justify-center px-3 py-2 text-xs font-semibold rounded-lg border transition-colors
                            {{ $preset === $kunci ? $kelasOpsiAktif : $kelasOpsiDiam }}">
                        {{ $label }}
                    </a>
                @endforeach
            </div>
        </div>

        {{-- Rentang manual --}}
        <form action="{{ route('admin.slot.index') }}" method="get" class="p-4 border-b border-slate-100 space-y-3">
            @if ($statusFilter)
                <input type="hidden" name="status" value="{{ $statusFilter }}">
            @endif

            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Rentang Kustom</p>

            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label for="filter-dari" class="block text-[11px] text-slate-500 mb-1">Dari</label>
                    <input type="date" id="filter-dari" name="dari" value="{{ $rentang['dari'] }}"
                        class="w-full text-xs bg-slate-50 border border-slate-300 rounded-lg px-2.5 py-2 text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white">
                </div>
                <div>
                    <label for="filter-sampai" class="block text-[11px] text-slate-500 mb-1">Sampai</label>
                    <input type="date" id="filter-sampai" name="sampai" value="{{ $rentang['sampai'] }}"
                        class="w-full text-xs bg-slate-50 border border-slate-300 rounded-lg px-2.5 py-2 text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white">
                </div>
            </div>

            <button type="submit"
                class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-bold rounded-lg bg-[#E5A919] text-[#1F3864] hover:bg-[#c48e0f] transition-colors cursor-pointer">
                Terapkan Rentang
            </button>
        </form>

        {{-- Status slot --}}
        <div class="p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2.5">Status Slot</p>
            <div class="grid grid-cols-2 gap-2">
                @foreach ([
        null => 'Semua',
        \App\Models\SlotJadwal::STATUS_DIBUKA => 'Dibuka',
        'penuh' => 'Penuh',
        \App\Models\SlotJadwal::STATUS_DITUTUP => 'Ditutup',
    ] as $kunci => $label)
                    <a href="{{ $urlStatus($kunci) }}"
                        class="inline-flex items-center justify-center px-3 py-2 text-xs font-semibold rounded-lg border transition-colors
                            {{ $statusFilter === $kunci ? $kelasOpsiAktif : $kelasOpsiDiam }}">
                        {{ $label }}
                    </a>
                @endforeach
            </div>
        </div>

        {{-- Ringkasan + reset --}}
        <div class="flex items-center justify-between gap-2 px-4 py-3 bg-slate-50 border-t border-slate-100">
            <span class="text-[11px] text-slate-500">
                <strong class="text-[#1F3864]">{{ $slot->count() }}</strong> slot ·
                {{ $rentang['label'] }}
            </span>

            @if ($adaFilter)
                <a href="{{ route('admin.slot.index') }}"
                    class="text-[11px] font-bold text-rose-600 hover:text-rose-700 hover:underline shrink-0">
                    Reset
                </a>
            @endif
        </div>
    </div>
</div>
