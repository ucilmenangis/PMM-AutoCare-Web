@php
    $adaKeuangan = collect($grafik['harian'])->contains(fn ($hari) => $hari['jasa'] != 0 || $hari['sparepart'] != 0 || $hari['lainnya'] != 0);
    $adaPesanan = collect($grafik['harian'])->contains(fn ($hari) => $hari['pesanan'] > 0 || $hari['selesai'] > 0);
@endphp
<section class="grid grid-cols-1 xl:grid-cols-2 gap-4" aria-label="Grafik laporan">
    @foreach ([['keuangan', 'Pendapatan', $adaKeuangan], ['pesanan', 'Pesanan dan mobil selesai', $adaPesanan], ['sparepart', 'Sparepart paling banyak dipakai', count($grafik['sparepart']) > 0]] as [$id, $judul, $ada])
        <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
            <h2 class="text-lg font-bold text-[#1F3864]">{{ $judul }}</h2>
            @if ($ada)
                <div class="relative h-72 mt-4"><canvas id="grafik-{{ $id }}" aria-label="{{ $judul }}" role="img"></canvas></div>
            @else
                <p class="text-sm text-slate-500 mt-4">Tidak ada data pada periode ini.</p>
            @endif
        </div>
    @endforeach
</section>
<script id="data-grafik-laporan" type="application/json">@json($grafik)</script>
@vite('resources/js/laporan-grafik.js')
