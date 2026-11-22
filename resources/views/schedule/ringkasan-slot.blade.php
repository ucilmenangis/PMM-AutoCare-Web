{{-- Kartu ketersediaan slot pada rentang yang sedang difilter. Semua angka berasal
     dari SlotController; persentase & rata-rata dihitung di sini agar tidak
     menambah query, dan tidak ada angka yang tampil dua kali. --}}
@php
    $totalSlot = $ringkasanSlot['total_slot'];
    $kuota = $ringkasanSlot['total_kuota'];
    $terisi = $ringkasanSlot['total_terisi'];
    // Kuota nol tidak boleh jadi pembagi. Hasilnya dipangkas ke 100 karena kuota
    // dijumlah lintas periode sementara jumlah mekanik aktif (plafon tiap slot)
    // bisa berubah, sehingga terisi bisa melampaui kapasitas slot lama.
    $persenTerisi = $kuota > 0 ? min(100, (int) round($terisi * 100 / $kuota)) : 0;
    // Rata-rata kuota tiap slot jam; hanya bermakna bila ada slot pada periode ini.
    $kuotaPerSlot = $totalSlot > 0 ? round($kuota / $totalSlot, 1) : 0;
    // Okupansi padat diberi warna peringatan, bukan warna normal.
    $padat = $persenTerisi >= 80;
@endphp

<section id="ringkasan-slot" aria-labelledby="judul-ringkasan-slot" class="space-y-4">

    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="judul-ringkasan-slot" class="text-lg font-bold text-[#1F3864] flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full bg-[#E5A919]" aria-hidden="true"></span>
            Ringkasan Ketersediaan Slot
        </h2>
        <span class="text-xs font-semibold text-slate-600 bg-white px-2.5 py-1 rounded-lg border border-slate-200">
            {{ $rentang['label'] }}
        </span>
    </div>

    <ul class="kartu-statistik grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 list-none p-0 m-0">

        <li class="kartu bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 hover:shadow-md hover:border-[#1F3864]/30 transition-all duration-200 flex flex-col justify-between group">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Slot Dibuka</h3>
                <div class="w-10 h-10 rounded-xl bg-[#1F3864]/10 text-[#1F3864] flex items-center justify-center group-hover:bg-[#1F3864] group-hover:text-white transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                    </svg>
                </div>
            </div>
            <div>
                <p class="angka text-2xl font-extrabold text-[#1F3864] tracking-tight">{{ $ringkasanSlot['slot_dibuka'] }} Slot</p>
                <span class="text-xs text-slate-500 mt-1 block">
                    {{ $totalSlot > 0 ? "dari {$totalSlot} slot pada periode ini" : 'Belum ada slot pada periode ini' }}
                </span>
            </div>
        </li>

        <li class="kartu bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 hover:shadow-md hover:border-emerald-500/30 transition-all duration-200 flex flex-col justify-between group">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Sisa Kuota</h3>
                <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center group-hover:bg-emerald-600 group-hover:text-white transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                    </svg>
                </div>
            </div>
            <div>
                <p class="angka text-2xl font-extrabold text-emerald-600 tracking-tight">{{ $ringkasanSlot['total_sisa'] }} Mobil</p>
                <span class="text-xs text-emerald-700 font-medium mt-1 block">
                    {{ $kuota > 0 ? "dari {$kuota} kuota kapasitas" : 'Kuota belum tersedia' }}
                </span>
            </div>
        </li>

        <li class="kartu bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 hover:shadow-md hover:border-[#E5A919]/50 transition-all duration-200 flex flex-col justify-between group">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Kuota Terpakai</h3>
                <div class="w-10 h-10 rounded-xl bg-[#E5A919]/15 text-[#543100] flex items-center justify-center group-hover:bg-[#E5A919] group-hover:text-white transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
            </div>
            <div>
                <p class="angka text-2xl font-extrabold text-[#E5A919] tracking-tight">{{ $terisi }} Mobil</p>

                {{-- Lebar bar memakai style inline karena nilainya baru diketahui saat render. --}}
                <div class="mt-2.5 h-1.5 w-full rounded-full bg-slate-100 overflow-hidden" role="progressbar"
                    aria-label="Kuota terpakai pada periode ini" aria-valuenow="{{ $persenTerisi }}" aria-valuemin="0"
                    aria-valuemax="100">
                    <div class="h-full rounded-full {{ $padat ? 'bg-rose-500' : 'bg-[#E5A919]' }}"
                        style="width: {{ $persenTerisi }}%"></div>
                </div>

                <span class="text-xs {{ $padat ? 'text-rose-700' : 'text-amber-700' }} font-medium mt-1.5 block">
                    {{ $persenTerisi }}% dari kuota periode ini{{ $kuotaPerSlot > 0 ? ", rata-rata {$kuotaPerSlot} mobil tiap jam" : '' }}
                </span>
            </div>
        </li>

        <li class="kartu bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 hover:shadow-md hover:border-slate-300 transition-all duration-200 flex flex-col justify-between group">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Slot Ditutup</h3>
                <div class="w-10 h-10 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center group-hover:bg-slate-700 group-hover:text-white transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"></path>
                    </svg>
                </div>
            </div>
            <div>
                <p class="angka text-2xl font-extrabold text-slate-700 tracking-tight">{{ $ringkasanSlot['slot_ditutup'] }} Slot</p>
                <span class="text-xs text-slate-500 mt-1 block">
                    {{ $ringkasanSlot['slot_ditutup'] > 0 ? 'Non-aktif sementara, tidak bisa dibooking' : 'Semua slot pada periode ini dibuka' }}
                </span>
            </div>
        </li>

    </ul>
</section>
