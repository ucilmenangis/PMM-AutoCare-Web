{{-- Jasa yang ditemukan mekanik saat dikerjakan; dikirim ke pelanggan untuk disetujui dulu. --}}
@php
    $idJasaPesanan = $pesanan->detailLayanan->pluck('id_layanan')->all();
    $pilihanJasa = $daftarLayanan
        ->reject(fn ($l) => in_array($l->id_layanan, $idJasaPesanan, true))
        ->map(fn ($l) => [
            'id' => $l->id_layanan,
            'nama' => $l->nama_layanan,
            'kategori' => $l->kategori,
            'harga' => 'Rp '.number_format((float) $l->harga_jasa, 0, ',', '.'),
        ])->values();
@endphp

<form id="form-jasa-tambahan" action="{{ route('admin.pesanan.layanan.store', $pesanan) }}"
    method="post" class="bg-slate-50/75 border border-slate-200 rounded-xl p-4 space-y-3">
    @csrf
    <fieldset @disabled($pesanan->menungguKedatangan()) class="space-y-3 min-w-0 disabled:opacity-60">
    <h3 class="text-xs font-bold text-slate-600 uppercase tracking-wider">{{ $pesanan->status === \App\Models\Pesanan::STATUS_DITERIMA ? 'Catat Estimasi Jasa' : 'Catat Jasa Tambahan' }}</h3>

    @if ($pilihanJasa->isEmpty())
        <p class="text-xs text-slate-500">Semua layanan aktif sudah ada di pesanan ini.</p>
    @else
        <div>
            <span class="block text-xs font-semibold text-slate-600 mb-1.5">Jasa</span>
            {{-- Layanan bisa bertambah lewat menu Layanan, jadi dropdown dengan kotak cari. --}}
            <script type="application/json" id="data-jasa-tambahan">@json($pilihanJasa)</script>
            <input type="hidden" id="jasa-id-layanan" name="id_layanan" value="">
            <div id="pilih-jasa" class="relative">
                <button type="button" id="pilih-jasa-tombol" aria-haspopup="listbox" aria-expanded="false"
                    aria-controls="pilih-jasa-panel"
                    class="w-full text-xs sm:text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 font-semibold shadow-sm flex items-center justify-between gap-2 text-left cursor-pointer focus:outline-none focus:ring-2 focus:ring-[#1F3864]">
                    <span id="pilih-jasa-label" class="truncate text-slate-400">Pilih jasa</span>
                    <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>
                <div id="pilih-jasa-panel"
                    class="hidden absolute z-30 mt-1 w-full bg-white border border-slate-200 rounded-xl shadow-lg overflow-hidden">
                    <div class="p-2 border-b border-slate-100">
                        <label for="pilih-jasa-cari" class="sr-only">Cari jasa</label>
                        <input type="search" id="pilih-jasa-cari" autocomplete="off"
                            role="combobox" aria-controls="pilih-jasa-daftar" aria-expanded="true"
                            placeholder="Ketik nama jasa"
                            class="w-full text-sm bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white">
                    </div>
                    <ul id="pilih-jasa-daftar" role="listbox" aria-label="Daftar jasa"
                        class="max-h-64 overflow-y-auto py-1"></ul>
                </div>
            </div>
        </div>

        <div>
            <label for="jasa-alasan" class="block text-xs font-semibold text-slate-600 mb-1.5">
                Alasan untuk pelanggan <span class="text-rose-500">*</span>
            </label>
            <textarea id="jasa-alasan" name="alasan" rows="2" required minlength="10" maxlength="255"
                placeholder="Contoh: Kampas rem depan tinggal 2 mm, batas aman 3 mm."
                class="w-full text-xs sm:text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1F3864] shadow-sm"></textarea>
        </div>

        @if ($pesanan->servis_ulang > 0)
            <label class="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50/70 p-3 cursor-pointer">
                <input type="checkbox" id="jasa-kerusakan-lain" name="kerusakan_lain" value="1"
                    class="mt-0.5 w-4 h-4 rounded border-amber-300 text-[#1F3864] focus:ring-[#1F3864]">
                <span>
                    <span class="block text-xs font-semibold text-amber-900">Kerusakan lain, bukan akibat servis ulang</span>
                    <span class="block text-[11px] text-amber-800 mt-0.5">
                        Tanpa centang, jasa Rp 0 dan tidak perlu persetujuan.
                    </span>
                </span>
            </label>
        @endif

        <div class="flex items-center justify-between gap-3 pt-1">
            <p class="text-[11px] text-slate-500 leading-relaxed">
                @if ($pesanan->menungguKedatangan())
                    Catat kedatangan mobil dulu.
                @elseif ($pesanan->id_pesanan_asal !== null && ! $pesanan->bukan_garansi)
                    Pesanan garansi: jasa dicatat Rp 0 dan langsung disetujui.
                @elseif ($pesanan->servis_ulang > 0)
                    Jasa tanpa centang kerusakan lain dicatat Rp 0.
                @else
                    Jasa ini dikirim ke pelanggan untuk disetujui dulu. Total bertambah setelah disetujui.
                @endif
            </p>
            <button type="submit"
                class="px-4 py-2.5 rounded-xl bg-[#1F3864] hover:bg-[#152747] text-white font-bold text-xs sm:text-sm transition-all shadow-md hover:shadow-lg cursor-pointer shrink-0">
                Kirim ke Pelanggan
            </button>
        </div>
    @endif
    </fieldset>
</form>
