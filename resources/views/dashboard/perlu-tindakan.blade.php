{{-- Panel tindakan: satu baris per alasan, lengkap dengan batas waktu dan apa
     yang terjadi kalau barisnya diabaikan. Baris bernilai nol sudah dibuang di
     controller, jadi angka yang tampil selalu bisa diklik. --}}
@php
    $totalTindakan = array_sum(array_column($perluTindakan, 'jumlah'));
    $jamHitung = \App\Support\WaktuBisnis::sekarang()->format('H:i');
@endphp

<section id="perlu-tindakan" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden"
    aria-labelledby="judul-perlu-tindakan">
    <header class="p-5 sm:p-6 border-b border-slate-100">
        <h2 id="judul-perlu-tindakan" class="text-lg font-bold text-[#1F3864]">Perlu Tindakan Hari Ini</h2>
        <p class="text-xs text-slate-500 mt-0.5" role="status" aria-atomic="true">
            @if ($totalTindakan > 0)
                {{ $totalTindakan }} pesanan menunggu keputusan admin · dihitung pukul {{ $jamHitung }} WIB
            @else
                Tidak ada pesanan yang menunggu keputusan · dihitung pukul {{ $jamHitung }} WIB
            @endif
        </p>
    </header>

    @if ($totalTindakan === 0)
        <div class="py-10 px-6 text-center">
            <div class="w-12 h-12 mx-auto rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center mb-3">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                </svg>
            </div>
            <p class="text-sm font-bold text-slate-700">Semua pesanan sudah di jalur</p>
            <p class="text-xs text-slate-500 mt-1">Antrean baru muncul di panel ini begitu butuh keputusan admin.</p>
        </div>
    @else
        <ul class="divide-y divide-slate-100">
            @foreach ($perluTindakan as $baris)
                <li
                    class="p-4 sm:px-6 sm:py-5 flex flex-col md:flex-row md:items-center gap-3 md:gap-4 hover:bg-slate-50/60 transition-colors">
                    <span
                        class="inline-flex items-center justify-center min-w-11 h-8 px-2.5 rounded-full bg-[#1F3864] text-white text-sm font-extrabold shrink-0">
                        {{ $baris['jumlah'] }}
                    </span>

                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold text-slate-800">{{ $baris['label'] }}</p>
                        <p class="text-xs text-slate-500 mt-0.5">
                            {{ $baris['batas'] }} · <span class="text-slate-600">Kalau dibiarkan: {{ $baris['bawaan'] }}.</span>
                        </p>
                    </div>

                    <a href="{{ $baris['url'] }}"
                        class="inline-flex items-center justify-center gap-2 h-10 px-4 rounded-xl bg-white border border-slate-300 text-xs sm:text-sm font-semibold text-[#1F3864] hover:bg-[#1F3864] hover:text-white transition-all whitespace-nowrap shrink-0">
                        <span>Buka daftar</span>
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                            aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                        <span class="sr-only">untuk {{ $baris['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
