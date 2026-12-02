@php
    $mobil = $pesanan->kendaraan();
    // Warna badge dari satu sumber, App\Support\StatusWarna.
    $badge = [\App\Support\StatusWarna::badgePesanan($pesanan), \App\Support\StatusWarna::titikPesanan($pesanan)];
@endphp

<header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 space-y-5">
    <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4">
        <div class="space-y-2">
            <a href="{{ route('admin.pesanan.index') }}"
                class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-[#1F3864] transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                </svg>
                Kembali ke daftar pesanan
            </a>

            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">
                    {{ $pesanan->kode_pesanan }}
                </h1>
                <span
                    class="badge inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-semibold border {{ $badge[0] }}"
                    data-status-pesanan="{{ $pesanan->status }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $badge[1] }}"></span>
                    {{ \App\Support\StatusWarna::labelPesanan($pesanan) }}
                </span>
            </div>
            @if ($pesanan->tidak_datang_at)
                <p class="text-xs text-rose-700">Pesanan Hangus</p>
            @endif
            @if ($pesanan->status === 'siap_dicek' && $pesanan->hari_inap > 0)
                <p class="text-xs text-rose-700">Belum diambil, {{ $pesanan->hari_inap }} hari terlambat</p>
            @endif
            @if ($pesanan->labelGaransi())
                <p class="text-xs font-semibold {{ $pesanan->bukan_garansi ? 'text-rose-700' : '' }}">
                    {{ $pesanan->labelGaransi() }}
                </p>
            @endif
            @if ($pesanan->servis_ulang >= 2 && in_array($pesanan->status, \App\Models\Pesanan::STATUS_AKTIF, true))
                <p class="text-xs font-semibold text-rose-700">
                    Sudah {{ $pesanan->servis_ulang }} kali servis ulang. Pertimbangkan berhenti dan ambil mobil.
                </p>
            @endif

            <p class="text-sm text-slate-500">
                Diajukan
                <time datetime="{{ $pesanan->waktu_pesan?->toIso8601String() }}" class="font-semibold text-slate-700">
                    {{ $pesanan->waktu_pesan ? \App\Support\WaktuBisnis::tampil($pesanan->waktu_pesan)->translatedFormat('l, d F Y, H:i') : '' }}
                </time>
                <span class="text-slate-400">({{ $pesanan->waktu_pesan ? \App\Support\WaktuBisnis::tampil($pesanan->waktu_pesan)->diffForHumans() : '' }})</span>
            </p>
        </div>

        {{-- Aksi sekunder dulu, lalu pemaju status. Tombol disusun blok 2 kolom yang
             dibatasi lebarnya dan diratakan ke kanan, jadi tidak berderet panjang
             selebar kartu; di ponsel tetap satu kolom penuh. --}}
        <div class="grid w-full grid-cols-1 gap-2 sm:ml-auto sm:w-[26rem] sm:max-w-full sm:grid-cols-2 lg:shrink-0">
            @can('kelola-panel')
                <div class="contents">
                    @if ($pesanan->dapatAjukanGaransi())
                        <a href="{{ route('admin.pesanan.create', ['garansi' => $pesanan->id_pesanan]) }}" class="inline-flex items-center justify-center h-9 px-3.5 rounded-xl bg-white hover:bg-slate-100 text-[#1F3864] border border-slate-300 font-semibold text-xs whitespace-nowrap transition-all shadow-sm">Buat Garansi</a>
                    @endif
                    @if ($pesanan->id_pesanan_asal !== null && ! $pesanan->bukan_garansi
                        && in_array($pesanan->status, ['diterima', 'dikerjakan'], true))
                        <button type="button"
                            class="btn-open-modal-bukan-garansi inline-flex items-center justify-center h-9 px-3.5 bg-white hover:bg-rose-50 text-rose-700 border border-rose-200 font-semibold text-xs rounded-xl whitespace-nowrap transition-all shadow-sm cursor-pointer"
                            data-kode="{{ $pesanan->kode_pesanan }}">
                            Bukan Garansi
                        </button>
                    @endif
                    @if ($pesanan->tidak_datang_at !== null && $pesanan->dimaafkan_at === null)
                        <button type="button" class="btn-maafkan inline-flex items-center justify-center h-9 px-3.5 rounded-xl bg-white hover:bg-slate-100 text-[#1F3864] border border-slate-300 font-semibold text-xs whitespace-nowrap transition-all shadow-sm"
                            data-url="{{ route('admin.pesanan.maafkan', $pesanan) }}" data-kode="{{ $pesanan->kode_pesanan }}">Maafkan</button>
                    @endif
                    @if ($pesanan->dapatDiubah())
                        <a href="{{ route('admin.pesanan.edit', $pesanan) }}"
                            class="inline-flex items-center justify-center gap-1.5 h-9 px-3.5 bg-white hover:bg-slate-100 text-[#1F3864] border border-slate-300 font-semibold text-xs rounded-xl whitespace-nowrap transition-all shadow-sm">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                </path>
                            </svg>
                            <span>Ubah Pesanan</span>
                        </a>
                    @endif

                    @if ($pesanan->dapatDihapus())
                        <button type="button"
                            class="btn-hapus-pesanan inline-flex items-center justify-center gap-1.5 h-9 px-3.5 bg-white hover:bg-rose-50 text-rose-700 border border-rose-200 font-semibold text-xs rounded-xl whitespace-nowrap transition-all shadow-sm cursor-pointer"
                            data-url="{{ route('admin.pesanan.destroy', $pesanan) }}"
                            data-kode="{{ $pesanan->kode_pesanan }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                </path>
                            </svg>
                            <span>Hapus</span>
                        </button>
                    @endif

                    {{-- Pesanan tanpa slot (misalnya pesan lewat telepon) bisa batal datang kapan saja --}}
                    @if ($pesanan->status === 'diterima' && $pesanan->id_slot === null)
                        <button type="button"
                            class="btn-tidak-datang inline-flex items-center justify-center gap-1.5 h-9 px-3.5 bg-white hover:bg-rose-50 text-rose-700 border border-rose-200 font-semibold text-xs rounded-xl whitespace-nowrap transition-all shadow-sm cursor-pointer"
                            data-url="{{ route('admin.pesanan.tidak-datang', $pesanan) }}"
                            data-kode="{{ $pesanan->kode_pesanan }}">
                            <span>Tidak Datang</span>
                        </button>
                    @endif
                </div>

                <div class="contents">
                    @if ($pesanan->status === 'menunggu')
                        <button type="button"
                            class="btn-open-modal inline-flex items-center justify-center gap-1.5 h-9 px-3.5 bg-[#1F3864] hover:bg-[#152747] text-white font-semibold text-xs rounded-xl whitespace-nowrap transition-all shadow-sm cursor-pointer"
                            data-id="{{ $pesanan->id_pesanan }}"
                            data-kode="{{ $pesanan->kode_pesanan }}"
                            data-pelanggan="{{ $pesanan->pelanggan?->nama }}"
                            data-mobil="{{ $mobil ? trim($mobil->merk.' '.$mobil->tipe).' ('.$mobil->plat_nomor.')' : '' }}"
                            data-terima-url="{{ route('admin.pesanan.terima', $pesanan) }}"
                            data-estimasi-menit="{{ $pesanan->totalEstimasiMenit() }}"
                            data-mulai-slot="{{ $pesanan->waktuMulaiSlot()?->copy()->utc()->toIso8601ZuluString() }}"
                            data-kategori="{{ implode(',', $pesanan->kategoriKeahlian()) }}"
                            data-tolak-url="{{ route('admin.pesanan.tolak', $pesanan) }}">
                            <svg class="w-4 h-4 shrink-0 text-[#E5A919]" fill="none" stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4">
                                </path>
                            </svg>
                            <span>Proses Pesanan (Terima / Tolak)</span>
                        </button>
                    @endif

                    {{-- Diterima → Mulai Kerjakan (mekanik mulai) --}}
                    @if ($pesanan->status === 'diterima' && $pesanan->datang_at === null)
                        <button type="button"
                            class="btn-mobil-datang inline-flex items-center justify-center gap-1.5 h-9 px-3.5 bg-[#1F3864] hover:bg-[#16294a] text-white font-semibold text-xs rounded-xl whitespace-nowrap transition-all shadow-sm cursor-pointer"
                            data-url="{{ route('admin.pesanan.datang', $pesanan) }}" data-kode="{{ $pesanan->kode_pesanan }}">
                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path
                                    d="M18.92 6.01C18.72 5.42 18.16 5 17.5 5h-11c-.66 0-1.21.42-1.42 1.01L3 12v8c0 .55.45 1 1 1h1c.55 0 1-.45 1-1v-1h12v1c0 .55.45 1 1 1h1c.55 0 1-.45 1-1v-8l-2.08-5.99zM6.5 16c-.83 0-1.5-.67-1.5-1.5S5.67 13 6.5 13s1.5.67 1.5 1.5S7.33 16 6.5 16zm11 0c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5zM5 11l1.5-4.5h11L19 11H5z" />
                            </svg>
                            <span>Mobil Datang</span>
                        </button>
                    @endif
                    @if ($pesanan->status === 'diterima')
                        <button type="button" @disabled($pesanan->datang_at === null)
                            class="btn-kerjakan-pesanan inline-flex items-center justify-center gap-1.5 h-9 px-3.5 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs rounded-xl whitespace-nowrap transition-all shadow-sm cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-indigo-600"
                            title="{{ $pesanan->datang_at === null ? 'Catat kedatangan mobil dulu' : 'Tandai mekanik mulai mengerjakan kendaraan' }}"
                            data-url="{{ route('admin.pesanan.kerjakan', $pesanan) }}"
                            data-kode="{{ $pesanan->kode_pesanan }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z">
                                </path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <span>Mulai Kerjakan</span>
                        </button>
                    @endif

                    {{-- Dikerjakan → buka form tes akhir, bukan kirim langsung --}}
                    @if ($pesanan->status === 'dikerjakan')
                        <button type="button"
                            class="btn-open-modal-siap-dicek inline-flex items-center justify-center gap-1.5 h-9 px-3.5 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs rounded-xl whitespace-nowrap transition-all shadow-sm cursor-pointer"
                            data-kode="{{ $pesanan->kode_pesanan }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M5 13l4 4L19 7"></path>
                            </svg>
                            <span>Siap Dicek</span>
                        </button>
                    @endif

                    @if ($pesanan->status === 'siap_dicek')
                        <button type="button"
                            class="btn-cek-oke inline-flex items-center justify-center gap-1.5 h-9 px-3.5 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs rounded-xl whitespace-nowrap transition-all shadow-sm cursor-pointer"
                            data-url="{{ route('admin.pesanan.cek-oke', $pesanan) }}" data-kode="{{ $pesanan->kode_pesanan }}">
                            <span>Mobil Sudah Oke</span>
                        </button>
                        <button type="button"
                            class="btn-open-modal-cek-bermasalah inline-flex items-center justify-center gap-1.5 h-9 px-3.5 bg-amber-500 hover:bg-amber-600 text-[#1F3864] font-semibold text-xs rounded-xl whitespace-nowrap transition-all shadow-sm cursor-pointer"
                            data-kode="{{ $pesanan->kode_pesanan }}">
                            <span>Masih Bermasalah</span>
                        </button>
                    @endif

                    {{-- Pelanggan memilih berhenti setelah servis ulang --}}
                    @if ($pesanan->dapatBerhenti())
                        <button type="button"
                            class="btn-open-modal-berhenti inline-flex items-center justify-center gap-1.5 h-9 px-3.5 bg-white hover:bg-rose-50 text-rose-700 border border-rose-200 font-semibold text-xs rounded-xl whitespace-nowrap transition-all shadow-sm cursor-pointer"
                            data-kode="{{ $pesanan->kode_pesanan }}">
                            <span>Berhenti dan Ambil Mobil</span>
                        </button>
                    @endif

                    {{-- Jadwalkan ulang deadline, hanya pesanan aktif yang sudah punya deadline (PRD § 7.4). --}}
                    @if (in_array($pesanan->status, ['diterima', 'dikerjakan']) && $pesanan->target_selesai_at)
                        <button type="button"
                            class="btn-open-modal-reschedule inline-flex items-center justify-center gap-1.5 h-9 px-3.5 bg-amber-500 hover:bg-amber-600 text-[#1F3864] font-semibold text-xs rounded-xl whitespace-nowrap transition-all shadow-sm cursor-pointer"
                            data-id="{{ $pesanan->id_pesanan }}"
                            data-kode="{{ $pesanan->kode_pesanan }}"
                            data-versi="{{ $pesanan->deadline_version }}"
                            data-target-sekarang="{{ \App\Support\WaktuBisnis::tampil($pesanan->target_selesai_at)->translatedFormat('d M Y, H:i') }}"
                            data-target-iso="{{ \App\Support\WaktuBisnis::tampil($pesanan->target_selesai_at)->format('Y-m-d\TH:i') }}"
                            data-ambang="{{ $pesanan->red_threshold_minutes }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15">
                                </path>
                            </svg>
                            <span>Jadwalkan Ulang</span>
                        </button>
                    @endif
                </div>
            @endcan
        </div>
    </div>

    @include('pesanan.pelacak', ['pelacak' => \App\Support\PelacakPesanan::susun($pesanan)])

    {{-- Pembatalan sistem karena estimasi ditolak atau tidak dijawab --}}
    @if ($pesanan->status === 'dibatalkan' && $pesanan->alasan_tolak)
        <div class="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 p-3.5" role="alert">
            <svg class="w-5 h-5 text-rose-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
            <div>
                <p class="text-sm font-bold text-rose-900">Keterangan Pembatalan</p>
                <p class="text-xs text-rose-800 mt-0.5 leading-relaxed">{{ $pesanan->alasan_tolak }}</p>
            </div>
        </div>
    @endif

    {{-- Catatan penutup saat pelanggan berhenti setelah servis ulang --}}
    @if ($pesanan->catatan_selesai)
        <div class="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 p-3.5" role="status">
            <svg class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
            <div>
                <p class="text-sm font-bold text-amber-900">Catatan Akhir Servis</p>
                <p class="text-xs text-amber-800 mt-0.5 leading-relaxed">{{ $pesanan->catatan_selesai }}</p>
            </div>
        </div>
    @endif

    {{-- Kedatangan pelanggan: muncul setelah toleransi keterlambatan habis (config app.toleransi_telat_menit) --}}
    @can('kelola-panel')
        @if ($pesanan->id_slot !== null && $pesanan->bolehTandaiKedatangan())
            @php
                $mulaiSlot = \App\Support\WaktuBisnis::gabung($pesanan->slot->tanggal, $pesanan->slot->jam_mulai);
            @endphp
            <div id="panel-kedatangan"
                class="flex flex-col md:flex-row md:items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3.5"
                role="status">
                <div>
                    <p class="text-sm font-bold text-amber-900">Pelanggan belum datang?</p>
                    <p class="text-xs text-amber-800 mt-0.5 leading-relaxed">
                        Jadwal mulai {{ $mulaiSlot->translatedFormat('d M Y, H:i') }} WIB; toleransi terlambat sampai
                        {{ \App\Support\WaktuBisnis::tampil($pesanan->batasTerlambat())->format('H:i') }} WIB.
                        Jika sudah datang, pilih Mulai Kerjakan.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2 shrink-0">
                    <button type="button"
                        class="btn-jadikan-walk-in inline-flex items-center justify-center h-9 px-3.5 rounded-xl bg-white hover:bg-amber-100 text-amber-900 border border-amber-300 font-semibold text-xs whitespace-nowrap transition-all shadow-sm cursor-pointer"
                        data-url="{{ route('admin.pesanan.walk-in', $pesanan) }}" data-kode="{{ $pesanan->kode_pesanan }}">
                        Datang Terlambat: Jadikan Walk-in
                    </button>
                    <button type="button"
                        class="btn-tidak-datang inline-flex items-center justify-center h-9 px-3.5 rounded-xl bg-white hover:bg-rose-50 text-rose-700 border border-rose-200 font-semibold text-xs whitespace-nowrap transition-all shadow-sm cursor-pointer"
                        data-url="{{ route('admin.pesanan.tidak-datang', $pesanan) }}" data-kode="{{ $pesanan->kode_pesanan }}">
                        Tidak Datang
                    </button>
                </div>
            </div>
        @endif
    @endcan
</header>
