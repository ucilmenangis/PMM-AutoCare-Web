{{-- Komisi sparepart bulan berjalan: selisih harga jual dan harga beli rata-rata. --}}
<section id="komisi-sparepart" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden"
    aria-labelledby="judul-komisi-sparepart">
    <header class="p-5 sm:p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-end justify-between gap-3">
        <div>
            <h2 id="judul-komisi-sparepart" class="text-lg font-bold text-[#1F3864]">Komisi Sparepart</h2>
            <p class="text-xs text-slate-500 mt-0.5">
                {{ $komisiSparepart['unit'] }} unit terpakai · {{ $komisiSparepart['label'] }} · selisih harga jual dan beli
            </p>
        </div>
        <p class="text-2xl font-extrabold text-emerald-600 tracking-tight">
            Rp {{ number_format($komisiSparepart['total'], 0, ',', '.') }}
        </p>
    </header>

    @if (empty($komisiSparepart['per_item']))
        <p class="py-8 px-6 text-center text-sm font-semibold text-slate-600">
            Belum ada pemakaian sparepart yang disetujui bulan ini.
        </p>
    @else
        <ul class="divide-y divide-slate-100">
            @foreach ($komisiSparepart['per_item'] as $baris)
                <li class="px-5 sm:px-6 py-3 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-800 truncate">{{ $baris['nama'] }}</p>
                        <p class="text-xs text-slate-500 mt-0.5">
                            {{ $baris['unit'] }} {{ $baris['satuan'] }} · penjualan
                            Rp {{ number_format($baris['penjualan'], 0, ',', '.') }}
                        </p>
                    </div>
                    <p class="text-sm font-bold text-emerald-700 whitespace-nowrap">
                        Rp {{ number_format($baris['margin'], 0, ',', '.') }}
                    </p>
                </li>
            @endforeach
        </ul>
    @endif
</section>
