{{-- Kartu statistik. Tujuh kartu, semuanya dari $ringkasan (DashboardController);
     kartu yang punya deret harian ikut menampilkan bar 14 hari. --}}
@php
    $ikon = [
        'klip' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01',
        'jam' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
        'roda' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 001.065-2.572c-.426-1.756-1.756-2.924 0-3.35z',
        'centang' => 'M5 13l4 4L19 7',
        'obrolan' => 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.86 9.86 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.076 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z',
        'orang' => 'M17 20h5v-2a4 4 0 00-8 0v2M9 11a4 4 0 100-8 4 4 0 000 8zm8-1a4 4 0 11-8 0',
    ];

    $kartu = [
        [
            'label' => 'Total Booking Hari Ini',
            'nilai' => $ringkasan['total_booking_hari_ini'],
            'keterangan' => 'Pesanan terdaftar',
            'angka' => 'text-[#1F3864]',
            'lambang' => 'bg-[#1F3864]/10 text-[#1F3864]',
            'ikon' => 'klip',
            'deret' => $tren['masuk'] ?? [],
            'satuan' => 'booking',
            'bar' => 'fill-[#1F3864]',
        ],
        [
            'label' => 'Menunggu Antrean Booking',
            'nilai' => $ringkasan['menunggu_antrean'],
            'keterangan' => 'Perlu dikonfirmasi & penugasan',
            'angka' => 'text-[#E5A919]',
            'lambang' => 'bg-[#E5A919]/15 text-[#543100]',
            'ikon' => 'jam',
        ],
        [
            'label' => 'Menunggu Persetujuan Pelanggan',
            'nilai' => $ringkasan['menunggu_persetujuan'] ?? 0,
            'keterangan' => 'Estimasi belum dijawab, batas 24 jam',
            'angka' => 'text-amber-600',
            'lambang' => 'bg-amber-50 text-amber-700',
            'ikon' => 'obrolan',
        ],
        [
            'label' => 'Sedang Dikerjakan',
            'nilai' => $ringkasan['sedang_dikerjakan'],
            'keterangan' => 'Pesanan dalam pengerjaan',
            'angka' => 'text-blue-700',
            'lambang' => 'bg-blue-50 text-blue-700',
            'ikon' => 'roda',
        ],
        [
            'label' => 'Perlu Penugasan Mekanik',
            'nilai' => $ringkasan['perlu_penugasan'] ?? 0,
            'keterangan' => 'Dikerjakan tanpa mekanik aktif',
            'angka' => 'text-indigo-700',
            'lambang' => 'bg-indigo-50 text-indigo-700',
            'ikon' => 'orang',
        ],
        [
            'label' => 'Selesai Hari Ini',
            'nilai' => $ringkasan['selesai_hari_ini'],
            'keterangan' => 'Servis tuntas hari ini',
            'angka' => 'text-emerald-600',
            'lambang' => 'bg-emerald-50 text-emerald-600',
            'ikon' => 'centang',
            'deret' => $tren['selesai'] ?? [],
            'satuan' => 'mobil selesai',
            'bar' => 'fill-emerald-500',
        ],
        [
            'label' => 'Lewat Deadline',
            'nilai' => $ringkasan['lewat_deadline'],
            'keterangan' => $ringkasan['lewat_deadline'] > 0 ? 'Perlu penjadwalan ulang' : 'Semua dalam target',
            'angka' => $ringkasan['lewat_deadline'] > 0 ? 'text-rose-600' : 'text-slate-400',
            'lambang' => 'bg-rose-50 text-rose-600',
            'ikon' => 'jam',
        ],
    ];
@endphp

<section id="ringkasan" aria-labelledby="judul-ringkasan" class="space-y-4">
    <div class="flex items-center justify-between">
        <h2 id="judul-ringkasan" class="text-lg font-bold text-[#1F3864] flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full bg-[#E5A919]"></span>
            Ringkasan Hari Ini
        </h2>
    </div>

    <ul class="kartu-statistik grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4 list-none p-0 m-0">
        @foreach ($kartu as $item)
            <li
                class="kartu bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 hover:shadow-md hover:border-[#1F3864]/30 transition-all duration-200 flex flex-col justify-between group">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ $item['label'] }}</h3>
                    <div
                        class="w-10 h-10 rounded-xl {{ $item['lambang'] }} flex items-center justify-center group-hover:bg-[#1F3864] group-hover:text-white transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="{{ $ikon[$item['ikon']] }}"></path>
                        </svg>
                    </div>
                </div>
                <div>
                    <p class="angka text-3xl font-extrabold {{ $item['angka'] }} tracking-tight">{{ $item['nilai'] }}</p>
                    <span class="text-xs text-slate-500 mt-1 block">{{ $item['keterangan'] }}</span>

                    @isset($item['deret'])
                        @include('dashboard.mini-tren', [
                            'deret' => $item['deret'],
                            'satuan' => $item['satuan'],
                            'kelas' => $item['bar'],
                        ])
                    @endisset
                </div>
            </li>
        @endforeach
    </ul>
</section>
