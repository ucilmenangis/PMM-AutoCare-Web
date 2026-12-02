{{-- Carousel tindakan: satu alasan per slide, berganti otomatis tiap 8 detik.
     Berhenti saat hover/fokus, tetap bisa digeser manual lewat panah dan titik. --}}
@php
    $totalTindakan = array_sum(array_column($perluTindakan, 'jumlah'));
    $jumlahSlide = count($perluTindakan);
    $jamHitung = \App\Support\WaktuBisnis::sekarang()->format('H:i');
@endphp

<section id="perlu-tindakan" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden"
    aria-labelledby="judul-perlu-tindakan">
    <header class="p-5 sm:p-6 border-b border-slate-100">
        <h2 id="judul-perlu-tindakan" class="text-lg font-bold text-[#1F3864]">Perlu Tindakan Hari Ini</h2>
        <p class="text-xs text-slate-500 mt-0.5" role="status" aria-atomic="true">
            @if ($totalTindakan > 0)
                {{ $totalTindakan }} pesanan menunggu keputusan admin · {{ $jumlahSlide }} jenis tindakan · dihitung pukul {{ $jamHitung }} WIB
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
        <div class="relative" data-carousel-tindakan data-interval="8000"
            aria-roledescription="carousel" aria-label="Daftar tindakan yang perlu dikerjakan">
            @foreach ($perluTindakan as $baris)
                <div class="carousel-slide p-4 sm:px-6 sm:py-5 {{ $loop->first ? '' : 'hidden' }}"
                    data-slide role="group" aria-roledescription="slide"
                    aria-label="{{ $loop->iteration }} dari {{ $jumlahSlide }}">
                    <div class="flex flex-col md:flex-row md:items-center gap-3 md:gap-4">
                        <span
                            class="inline-flex items-center justify-center min-w-11 h-9 px-2.5 rounded-full bg-[#1F3864] text-white text-sm font-extrabold shrink-0">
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
                    </div>
                </div>
            @endforeach

            @if ($jumlahSlide > 1)
                <div class="flex items-center justify-between gap-3 px-4 sm:px-6 py-3 border-t border-slate-100 bg-slate-50/60">
                    <div class="flex items-center gap-2" data-carousel-dots>
                        @foreach ($perluTindakan as $baris)
                            <button type="button" data-dot aria-label="Tampilkan tindakan {{ $loop->iteration }}"
                                class="w-2.5 h-2.5 rounded-full transition-colors cursor-pointer {{ $loop->first ? 'bg-[#1F3864]' : 'bg-slate-300 hover:bg-slate-400' }}"></button>
                        @endforeach
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="text-xs font-semibold text-slate-500" data-carousel-hitung>1 / {{ $jumlahSlide }}</span>
                        <button type="button" data-carousel-prev aria-label="Tindakan sebelumnya"
                            class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                            </svg>
                        </button>
                        <button type="button" data-carousel-next aria-label="Tindakan berikutnya"
                            class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                            </svg>
                        </button>
                    </div>
                </div>
            @endif
        </div>

        <script>
            (function () {
                const akar = document.querySelector('[data-carousel-tindakan]');
                if (!akar || akar.dataset.siap === '1') return;
                akar.dataset.siap = '1';

                const slide = Array.from(akar.querySelectorAll('[data-slide]'));
                const titik = Array.from(akar.querySelectorAll('[data-dot]'));
                const hitung = akar.querySelector('[data-carousel-hitung]');
                const jeda = Number(akar.dataset.interval || 8000);
                const kurangiGerak = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                let aktif = 0;
                let timer = null;

                function tampilkan(ke) {
                    aktif = (ke + slide.length) % slide.length;
                    slide.forEach((el, i) => el.classList.toggle('hidden', i !== aktif));
                    titik.forEach((el, i) => {
                        el.classList.toggle('bg-[#1F3864]', i === aktif);
                        el.classList.toggle('bg-slate-300', i !== aktif);
                        if (i === aktif) {
                            el.setAttribute('aria-current', 'true');
                        } else {
                            el.removeAttribute('aria-current');
                        }
                    });
                    if (hitung) hitung.textContent = (aktif + 1) + ' / ' + slide.length;
                }

                function mulai() {
                    if (kurangiGerak || slide.length < 2) return;
                    hentikan();
                    timer = window.setInterval(() => tampilkan(aktif + 1), jeda);
                }

                function hentikan() {
                    if (timer) {
                        window.clearInterval(timer);
                        timer = null;
                    }
                }

                akar.querySelector('[data-carousel-next]')?.addEventListener('click', () => {
                    tampilkan(aktif + 1);
                    mulai();
                });
                akar.querySelector('[data-carousel-prev]')?.addEventListener('click', () => {
                    tampilkan(aktif - 1);
                    mulai();
                });
                titik.forEach((el, i) => el.addEventListener('click', () => {
                    tampilkan(i);
                    mulai();
                }));

                akar.addEventListener('mouseenter', hentikan);
                akar.addEventListener('mouseleave', mulai);
                akar.addEventListener('focusin', hentikan);
                akar.addEventListener('focusout', mulai);
                document.addEventListener('visibilitychange', () => {
                    document.hidden ? hentikan() : mulai();
                });

                tampilkan(0);
                mulai();
            })();
        </script>
    @endif
</section>
