{{-- Bar 14 hari di dalam kartu statistik. Bentuknya SVG tanpa pustaka apa pun:
     angkanya sudah dihitung dashboard, jadi kartu tidak menunggu Chart.js. --}}
@php
    $deret = $deret ?? [];
    $punyaDeret = count($deret) >= 4;
    $tertinggi = $punyaDeret ? max(1, max($deret)) : 1;
    $satuan = $satuan ?? 'pesanan';
    $total = array_sum($deret);
    $rata = count($deret) > 0 ? round($total / count($deret), 1) : 0;
@endphp

@if ($punyaDeret)
    <div class="mt-3">
        <svg class="w-full h-7" viewBox="0 0 {{ count($deret) * 6 }} 28" preserveAspectRatio="none" aria-hidden="true">
            @foreach ($deret as $indeks => $nilai)
                @php
                    $tinggi = $nilai > 0 ? max(2, round(($nilai / $tertinggi) * 28)) : 1;
                @endphp
                <rect x="{{ $indeks * 6 }}" y="{{ 28 - $tinggi }}" width="4" height="{{ $tinggi }}" rx="1"
                    class="{{ $nilai > 0 ? $kelas : 'fill-slate-200' }}"></rect>
            @endforeach
        </svg>
        <p class="text-[11px] text-slate-400 mt-1">
            {{ count($deret) }} hari terakhir: total {{ $total }} {{ $satuan }}, rata-rata
            {{ number_format($rata, 1, ',', '.') }} per hari
        </p>
    </div>
@endif
