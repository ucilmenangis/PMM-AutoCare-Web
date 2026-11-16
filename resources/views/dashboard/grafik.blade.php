{{-- Panel grafik harian hasil revisi dosen: pergerakan data harus terlihat.
     Angkanya tetap disajikan sebagai tabel di bawah grafik, jadi pembaca layar,
     pengguna tanpa JavaScript, dan pengecekan manual memakai angka yang sama. --}}
@php
    $dataGrafik = [
        'label' => array_column($tren['hari'], 'label'),
        'masuk' => $tren['masuk'],
        'selesai' => $tren['selesai'],
        'jasa' => $tren['jasa'],
        'sparepart' => $tren['sparepart'],
    ];
@endphp
<section id="grafik-harian"
    class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden"
    aria-labelledby="judul-grafik-harian">
    <header
        class="p-5 sm:p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-end justify-between gap-3">
        <div>
            <h2 id="judul-grafik-harian" class="text-lg font-bold text-[#1F3864]">Pergerakan Data</h2>
            <p class="text-xs text-slate-500 mt-0.5">
                {{ $rentangTren }} hari terakhir, menurut kalender bengkel WIB. Biaya dihitung dari rincian pesanan
                yang sudah dibayar lunas.
            </p>
        </div>

        <div role="group" aria-label="Pilih rentang grafik" class="inline-flex items-center gap-1 rounded-xl bg-slate-100 p-1 shrink-0">
            @foreach ($rentangTersedia as $pilihan)
                @php $aktifPilihan = $pilihan === $rentangTren; @endphp
                <a href="{{ route('admin.dashboard', ['rentang' => $pilihan]) }}"
                    @if ($aktifPilihan) aria-current="true" @endif
                    class="rounded-lg px-3 py-1.5 text-xs transition-all {{ $aktifPilihan ? 'bg-white text-[#1F3864] font-bold shadow-sm' : 'text-slate-500 hover:text-[#1F3864] font-semibold' }}">
                    {{ $pilihan }} hari
                </a>
            @endforeach
        </div>
    </header>

    <div class="p-5 sm:p-6 grid gap-6 lg:grid-cols-2">
        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-slate-700">Aktivitas harian</h3>
                <div class="flex flex-wrap gap-1.5" data-grafik-kontrol>
                    <button type="button" data-grafik="aktivitas" data-seri="0" aria-pressed="true"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50 transition-colors cursor-pointer">
                        <span class="w-3 h-0.5 bg-[#1F3864] shrink-0" aria-hidden="true"></span>
                        <span>Pesanan masuk</span>
                    </button>
                    <button type="button" data-grafik="aktivitas" data-seri="1" aria-pressed="true"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50 transition-colors cursor-pointer">
                        <span class="w-3 h-0.5 border-t-2 border-dashed border-emerald-600 shrink-0" aria-hidden="true"></span>
                        <span>Kendaraan selesai</span>
                    </button>
                </div>
            </div>

            <div class="relative h-64">
                <div data-skeleton role="status" aria-label="Grafik aktivitas sedang dimuat"
                    class="absolute inset-0 rounded-xl bg-slate-100 animate-pulse motion-reduce:animate-none"></div>
                <canvas id="grafik-aktivitas" role="img"
                    aria-label="Grafik garis pesanan masuk dan kendaraan selesai per hari. Angka lengkapnya ada di tabel Angka per hari."></canvas>
            </div>

            <p data-grafik-error hidden class="text-xs text-rose-700">
                Grafik tidak dapat dimuat. Semua angka tetap ada di tabel Angka per hari.
            </p>
        </div>

        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-slate-700">Biaya pesanan lunas</h3>
                <div class="flex flex-wrap gap-1.5" data-grafik-kontrol>
                    <button type="button" data-grafik="biaya" data-seri="0" aria-pressed="true"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50 transition-colors cursor-pointer">
                        <span class="w-2.5 h-2.5 rounded-sm bg-[#1F3864] shrink-0" aria-hidden="true"></span>
                        <span>Jasa</span>
                    </button>
                    <button type="button" data-grafik="biaya" data-seri="1" aria-pressed="true"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50 transition-colors cursor-pointer">
                        <span class="w-2.5 h-2.5 rounded-sm bg-[#E5A919] shrink-0" aria-hidden="true"></span>
                        <span>Sparepart</span>
                    </button>
                </div>
            </div>

            <div class="relative h-64">
                <div data-skeleton role="status" aria-label="Grafik biaya sedang dimuat"
                    class="absolute inset-0 rounded-xl bg-slate-100 animate-pulse motion-reduce:animate-none"></div>
                <canvas id="grafik-biaya" role="img"
                    aria-label="Grafik batang jasa dan sparepart per hari. Angka lengkapnya ada di tabel Angka per hari."></canvas>
            </div>

            <p data-grafik-error hidden class="text-xs text-rose-700">
                Grafik tidak dapat dimuat. Semua angka tetap ada di tabel Angka per hari.
            </p>
        </div>
    </div>

    <div class="px-5 sm:px-6 pb-6">
        <h3 id="judul-tabel-harian" class="text-sm font-bold text-slate-700 mb-2">Angka per hari</h3>
        <div class="border border-slate-200 rounded-xl overflow-hidden">
            <div class="max-h-80 overflow-y-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <caption class="sr-only">Angka harian yang digambar pada dua grafik di atas</caption>
                    <thead>
                        <tr class="bg-slate-50/75 text-slate-500 font-bold uppercase tracking-wider border-b border-slate-200/80">
                            <th scope="col" class="py-2 px-3 sticky top-0 bg-slate-50/95 backdrop-blur">Tanggal</th>
                            <th scope="col" class="py-2 px-3 text-right sticky top-0 bg-slate-50/95 backdrop-blur">Masuk</th>
                            <th scope="col" class="py-2 px-3 text-right sticky top-0 bg-slate-50/95 backdrop-blur">Selesai</th>
                            <th scope="col" class="py-2 px-3 text-right sticky top-0 bg-slate-50/95 backdrop-blur">Jasa</th>
                            <th scope="col" class="py-2 px-3 text-right sticky top-0 bg-slate-50/95 backdrop-blur">Sparepart</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($tren['hari'] as $hari)
                            <tr class="hover:bg-slate-50/60 transition-colors">
                                <th scope="row" class="py-2 px-3 font-semibold text-slate-700 whitespace-nowrap">
                                    {{ $hari['label'] }}
                                </th>
                                <td class="py-2 px-3 text-right tabular-nums {{ $hari['masuk'] > 0 ? 'text-slate-800' : 'text-slate-400' }}">
                                    {{ $hari['masuk'] }}
                                </td>
                                <td class="py-2 px-3 text-right tabular-nums {{ $hari['selesai'] > 0 ? 'text-slate-800' : 'text-slate-400' }}">
                                    {{ $hari['selesai'] }}
                                </td>
                                <td class="py-2 px-3 text-right tabular-nums whitespace-nowrap {{ $hari['jasa'] > 0 ? 'text-slate-800' : 'text-slate-400' }}">
                                    @if ($hari['jasa'] > 0) Rp {{ number_format($hari['jasa'], 0, ',', '.') }} @else — @endif
                                </td>
                                <td class="py-2 px-3 text-right tabular-nums whitespace-nowrap {{ $hari['sparepart'] > 0 ? 'text-slate-800' : 'text-slate-400' }}">
                                    @if ($hari['sparepart'] > 0) Rp {{ number_format($hari['sparepart'], 0, ',', '.') }} @else — @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script type="application/json" id="data-grafik-harian">@json($dataGrafik)</script>
</section>

@vite('resources/js/grafik.js')
