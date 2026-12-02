@php
    $totalPemakaian = (float) $pesanan->detailSparepart
        ->where('status_persetujuan', \App\Models\DetailSparepart::PERSETUJUAN_DISETUJUI)
        ->sum('subtotal');
@endphp

<section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-5 sm:p-6 space-y-4"
    aria-labelledby="judul-sparepart-pesanan">
    <header class="border-b border-slate-100 pb-4">
        <h2 id="judul-sparepart-pesanan" class="text-lg font-bold text-[#1F3864]">Pemakaian Sparepart</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            Sparepart dipakai mekanik; hasil pemeriksaan atau tambahan menunggu persetujuan pelanggan.
        </p>
    </header>

    @if ($pesanan->detailSparepart->isEmpty())
        <p class="text-sm text-slate-500 italic py-4 text-center">
            Belum ada sparepart yang dicatat untuk pesanan ini.
        </p>
    @else
        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-left text-sm border-collapse">
                <caption class="sr-only">Sparepart yang dipakai pada pesanan ini</caption>
                <thead>
                    <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider">
                        <th scope="col" class="py-3 px-4">Nama Sparepart</th>
                        <th scope="col" class="py-3 px-4">Satuan</th>
                        <th scope="col" class="py-3 px-4 text-center">Jumlah</th>
                        <th scope="col" class="py-3 px-4 text-right">Harga</th>
                        <th scope="col" class="py-3 px-4 text-right">Subtotal</th>
                        @if ($bolehUbahRincian)
                            <th scope="col" class="py-3 px-4 text-right">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($pesanan->detailSparepart as $detail)
                        <tr class="hover:bg-slate-50/60 transition-colors">
                            <td class="py-3 px-4 font-semibold text-[#1F3864]">
                                {{ $detail->sparepart?->nama ?? '—' }}
                                @include('pesanan.label-persetujuan', ['detail' => $detail])
                            </td>
                            <td class="py-3 px-4 text-slate-600 text-xs">{{ $detail->sparepart?->satuan }}</td>
                            <td class="py-3 px-4 text-center text-slate-700">{{ $detail->jumlah }}</td>
                            <td class="py-3 px-4 text-right text-slate-700 whitespace-nowrap">
                                Rp {{ number_format((float) $detail->harga, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-right font-bold text-slate-800 whitespace-nowrap">
                                Rp {{ number_format((float) $detail->subtotal, 0, ',', '.') }}
                            </td>
                            @if ($bolehUbahRincian)
                                <td class="py-3 px-4 text-right">
                                    <button type="button"
                                        class="btn-hapus-pemakaian inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-600 hover:text-white transition-all cursor-pointer"
                                        title="Batalkan pemakaian ini. Stok dikembalikan bila sudah dipakai."
                                        data-nama="{{ $detail->sparepart?->nama }}"
                                        data-jumlah="{{ $detail->jumlah }}"
                                        data-satuan="{{ $detail->sparepart?->satuan }}"
                                        data-url="{{ route('admin.pesanan.sparepart.destroy', [$pesanan, $detail->id_detail]) }}">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                            </path>
                                        </svg>
                                        <span>Batal</span>
                                    </button>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="bg-slate-50/75 border-t border-slate-200">
                        <td colspan="{{ $bolehUbahRincian ? 5 : 4 }}"
                            class="py-3 px-4 text-right text-xs font-bold text-slate-500 uppercase">
                            Total Sparepart
                        </td>
                        <td class="py-3 px-4 text-right font-extrabold text-[#1F3864] whitespace-nowrap">
                            Rp {{ number_format($totalPemakaian, 0, ',', '.') }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif

    {{-- Form catat pemakaian, atau keterangan bila status tidak mengizinkan --}}
    @if ($bolehUbahRincian)
        @if ($daftarSparepart->isEmpty())
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
                <p class="text-xs text-amber-900 leading-relaxed">
                    <strong>Tidak ada sparepart dengan stok tersedia.</strong>
                    Tambahkan stok di menu
                    <a href="{{ route('admin.sparepart.index') }}"
                        class="font-semibold underline hover:text-amber-700">Master Data Sparepart</a>.
                </p>
            </div>
        @else
            <form id="form-catat-sparepart" action="{{ route('admin.pesanan.sparepart.store', $pesanan) }}"
                method="post" class="bg-slate-50/75 border border-slate-200 rounded-xl p-4 space-y-3">
                @csrf
                <fieldset @disabled($pesanan->menungguKedatangan()) class="space-y-3 min-w-0 disabled:opacity-60">
                <div class="flex items-center gap-2">
                    <svg class="w-4 h-4 text-[#1F3864]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                    </svg>
                    <h3 class="text-xs font-bold text-slate-600 uppercase tracking-wider">{{ $pesanan->status === \App\Models\Pesanan::STATUS_DITERIMA ? 'Catat Estimasi Sparepart' : 'Catat Sparepart Tambahan' }}</h3>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <span class="block text-xs font-semibold text-slate-600 mb-1.5">Sparepart</span>
                        {{-- Sparepart bisa ratusan, jadi pakai dropdown dengan kotak cari (pola sama dengan pilih pelanggan). --}}
                        @php
                            $pilihanSparepart = $daftarSparepart->map(fn ($s) => [
                                'id' => $s->id_sparepart,
                                'nama' => $s->nama,
                                'satuan' => $s->satuan,
                                'stok' => $s->stok,
                                'harga' => 'Rp '.number_format((float) $s->harga, 0, ',', '.'),
                            ])->values();
                        @endphp
                        <script type="application/json" id="data-sparepart-pesanan">@json($pilihanSparepart)</script>
                        <input type="hidden" id="catat-id-sparepart" name="id_sparepart" value="">
                        <div id="pilih-sparepart" class="relative">
                            <button type="button" id="pilih-sparepart-tombol" aria-haspopup="listbox" aria-expanded="false"
                                aria-controls="pilih-sparepart-panel"
                                class="w-full text-xs sm:text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 font-semibold shadow-sm flex items-center justify-between gap-2 text-left cursor-pointer focus:outline-none focus:ring-2 focus:ring-[#1F3864]">
                                <span id="pilih-sparepart-label" class="truncate text-slate-400">Pilih sparepart</span>
                                <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="pilih-sparepart-panel"
                                class="hidden absolute z-30 mt-1 w-full bg-white border border-slate-200 rounded-xl shadow-lg overflow-hidden">
                                <div class="p-2 border-b border-slate-100">
                                    <label for="pilih-sparepart-cari" class="sr-only">Cari sparepart</label>
                                    <input type="search" id="pilih-sparepart-cari" autocomplete="off"
                                        role="combobox" aria-controls="pilih-sparepart-daftar" aria-expanded="true"
                                        placeholder="Ketik nama sparepart"
                                        class="w-full text-sm bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white">
                                </div>
                                <ul id="pilih-sparepart-daftar" role="listbox" aria-label="Daftar sparepart"
                                    class="max-h-64 overflow-y-auto py-1"></ul>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="catat-jumlah"
                            class="block text-xs font-semibold text-slate-600 mb-1.5">Jumlah</label>
                        <input type="number" id="catat-jumlah" name="jumlah" required min="1" max="{{ \App\Models\Sparepart::JUMLAH_PAKAI_MAKS }}" value="1"
                            class="w-full text-xs sm:text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] font-semibold shadow-sm">
                    </div>
                </div>

                {{-- Alasan wajib saat dikerjakan; saat diterima opsional sebagai estimasi awal. --}}
                @if ($pesanan->status === \App\Models\Pesanan::STATUS_DIKERJAKAN)
                    <div>
                        <label for="catat-alasan" class="block text-xs font-semibold text-slate-600 mb-1.5">
                            Alasan untuk pelanggan <span class="text-rose-500">*</span>
                        </label>
                        <textarea id="catat-alasan" name="alasan" rows="2" required minlength="10" maxlength="255"
                            placeholder="Contoh: Ketebalan kampas tinggal 2 mm, batas aman 3 mm."
                            class="w-full text-xs sm:text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1F3864] shadow-sm"></textarea>
                    </div>
                @elseif ($pesanan->status === \App\Models\Pesanan::STATUS_DITERIMA)
                    <div>
                        <label for="catat-alasan" class="block text-xs font-semibold text-slate-600 mb-1.5">
                            Alasan untuk pelanggan (opsional)
                        </label>
                        <textarea id="catat-alasan" name="alasan" rows="2" maxlength="255"
                            placeholder="Contoh: Busi sudah aus, perlu diganti agar mesin tidak bergetar."
                            class="w-full text-xs sm:text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1F3864] shadow-sm"></textarea>
                    </div>
                @endif

                @if ($pesanan->servis_ulang > 0 && $pesanan->status === \App\Models\Pesanan::STATUS_DIKERJAKAN)
                    <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-3 space-y-3">
                        <label class="flex items-start gap-3 cursor-pointer">
                            <input type="checkbox" id="catat-ditanggung-bengkel" name="ditanggung_bengkel" value="1"
                                class="mt-0.5 w-4 h-4 rounded border-amber-300 text-[#1F3864] focus:ring-[#1F3864]">
                            <span>
                                <span class="block text-xs font-semibold text-amber-900">Ditanggung bengkel</span>
                                <span class="block text-[11px] text-amber-800 mt-0.5">
                                    Stok tetap berkurang; tagihan sparepart menjadi Rp 0.
                                </span>
                            </span>
                        </label>

                        <div id="catat-alasan-ditanggung-wadah" class="hidden">
                            <label for="catat-alasan-ditanggung" class="block text-xs font-semibold text-slate-600 mb-1.5">
                                Alasan ditanggung <span class="text-rose-500">*</span>
                            </label>
                            <textarea id="catat-alasan-ditanggung" name="alasan_ditanggung" rows="2" minlength="10" maxlength="255"
                                placeholder="Contoh: Sparepart pengganti rusak lagi setelah servis ulang."
                                class="w-full text-xs sm:text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1F3864] shadow-sm"></textarea>
                        </div>
                    </div>
                @endif

                <div class="flex items-center justify-between gap-3 pt-1">
                    <p class="text-[11px] text-slate-500 leading-relaxed">
                        @if ($pesanan->menungguKedatangan())
                            Catat kedatangan mobil dulu.
                        @elseif ($pesanan->status === \App\Models\Pesanan::STATUS_DIKERJAKAN)
                            Sparepart dikirim ke pelanggan untuk disetujui dulu.
                        @elseif ($pesanan->status === \App\Models\Pesanan::STATUS_DITERIMA)
                            Menjadi estimasi awal; stok berkurang setelah disetujui.
                        @else
                            Stok berkurang otomatis dan total biaya diperbarui.
                        @endif
                    </p>
                    <button type="submit"
                        class="px-4 py-2.5 rounded-xl bg-[#1F3864] hover:bg-[#152747] text-white font-bold text-xs sm:text-sm transition-all shadow-md hover:shadow-lg inline-flex items-center gap-2 cursor-pointer shrink-0">
                        <svg class="w-4 h-4 text-[#E5A919]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7">
                            </path>
                        </svg>
                        Catat Pemakaian
                    </button>
                </div>
                </fieldset>
            </form>
        @endif
    @else
        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
            <p class="text-xs text-slate-600 leading-relaxed">
                <strong class="text-slate-700">Rincian terkunci</strong> karena pesanan
                berstatus <span class="font-semibold">{{ $pesanan->status }}</span>.
                @if ($pesanan->status === 'menunggu')
                    Terima pesanan dulu untuk mencatat pemakaian.
                @else
                    Nota pesanan ini sudah final.
                @endif
            </p>
        </div>
    @endif
</section>
