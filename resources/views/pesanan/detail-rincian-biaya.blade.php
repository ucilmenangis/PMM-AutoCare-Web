@php
    $semuaSparepart = $pesanan->detailSparepart;
    $subtotalJasa = (float) $pesanan->detailLayanan
        ->where('status_persetujuan', \App\Models\DetailLayanan::PERSETUJUAN_DISETUJUI)->sum('subtotal');
    $subtotalSparepart = (float) $semuaSparepart
        ->where('status_persetujuan', \App\Models\DetailSparepart::PERSETUJUAN_DISETUJUI)->sum('subtotal');
    $bolehJasaTambahan = $bolehUbahRincian && in_array($pesanan->status, [
        \App\Models\Pesanan::STATUS_DITERIMA,
        \App\Models\Pesanan::STATUS_DIKERJAKAN,
    ], true);
@endphp

<section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden"
    aria-labelledby="judul-rincian-biaya">
    <header class="section-header p-5 sm:p-6 border-b border-slate-100">
        <h2 id="judul-rincian-biaya" class="text-lg font-bold text-[#1F3864]">Rincian Biaya Servis</h2>
        <p class="text-xs text-slate-500 mt-0.5">Layanan dari booking dan hasil pemeriksaan bengkel</p>
        @if ($pesanan->pesananAsal)
            <p class="text-xs font-semibold">Garansi dari {{ $pesanan->pesananAsal->kode_pesanan }}</p>
        @endif
    </header>

    <div class="p-5 sm:p-6 space-y-3">
        <h3 id="judul-jasa-pesanan" class="text-xs font-bold text-slate-500 uppercase tracking-wider">Layanan (Jasa)</h3>

        @if ($pesanan->detailLayanan->isEmpty())
            <p class="text-sm text-slate-500 italic">Belum ada layanan yang tercatat.</p>
        @else
            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full text-left text-sm border-collapse">
                    <caption class="sr-only">Rincian layanan jasa pada pesanan ini</caption>
                    <thead>
                        <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider">
                            <th scope="col" class="py-3 px-4">Nama Layanan</th>
                            <th scope="col" class="py-3 px-4 text-center">Jumlah</th>
                            <th scope="col" class="py-3 px-4 text-right">Harga Jasa</th>
                            <th scope="col" class="py-3 px-4 text-right">Subtotal</th>
                            @if ($bolehJasaTambahan)
                                <th scope="col" class="py-3 px-4 text-right">Aksi</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($pesanan->detailLayanan as $detail)
                            <tr class="hover:bg-slate-50/60 transition-colors">
                                <td class="py-3 px-4 font-semibold text-[#1F3864]">
                                    {{ $detail->layanan?->nama_layanan ?? '—' }}
                                    @include('pesanan.label-persetujuan', ['detail' => $detail])
                                </td>
                                <td class="py-3 px-4 text-center text-slate-700">{{ $detail->jumlah }}×</td>
                                <td class="py-3 px-4 text-right text-slate-700 whitespace-nowrap">
                                    Rp {{ number_format((float) $detail->harga_jasa, 0, ',', '.') }}
                                </td>
                                <td class="py-3 px-4 text-right font-bold text-slate-800 whitespace-nowrap">
                                    Rp {{ number_format((float) $detail->subtotal, 0, ',', '.') }}
                                </td>
                                @if ($bolehJasaTambahan)
                                    <td class="py-3 px-4 text-right">
                                        {{-- Hanya jasa tambahan yang bisa dibatalkan; jasa awal diubah lewat Ubah Pesanan. --}}
                                        @if ($detail->alasan !== null)
                                            <button type="button"
                                                class="btn-batal-jasa inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-600 hover:text-white transition-all cursor-pointer"
                                                data-nama="{{ $detail->layanan?->nama_layanan }}"
                                                data-url="{{ route('admin.pesanan.layanan.destroy', [$pesanan, $detail->id_detail]) }}">
                                                Batal
                                            </button>
                                        @else
                                            <span class="text-[11px] text-slate-400">Jasa awal</span>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-slate-50/75 border-t border-slate-200">
                            <td colspan="3" class="py-3 px-4 text-right text-xs font-bold text-slate-500 uppercase">
                                Subtotal Jasa (disetujui)
                            </td>
                            <td class="py-3 px-4 text-right font-extrabold text-[#1F3864] whitespace-nowrap">
                                Rp {{ number_format($subtotalJasa, 0, ',', '.') }}
                            </td>
                            @if ($bolehJasaTambahan)
                                <td></td>
                            @endif
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif

        @if ($bolehJasaTambahan)
            @include('pesanan.form-jasa-tambahan')
        @endif
    </div>

    <div class="p-5 sm:p-6 pt-0 space-y-3">
        <h3 class="text-xs font-bold text-slate-500 uppercase tracking-wider">Sparepart</h3>

        @if ($semuaSparepart->isEmpty())
            <p class="text-sm text-slate-500 italic">
                Tidak ada sparepart yang dicatat pada pesanan ini.
            </p>
        @else
            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full text-left text-sm border-collapse">
                    <caption class="sr-only">Rincian sparepart yang dipakai</caption>
                    <thead>
                        <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider">
                            <th scope="col" class="py-3 px-4">Nama Sparepart</th>
                            <th scope="col" class="py-3 px-4">Satuan</th>
                            <th scope="col" class="py-3 px-4 text-center">Jumlah</th>
                            <th scope="col" class="py-3 px-4 text-right">Harga</th>
                            <th scope="col" class="py-3 px-4 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($semuaSparepart as $detail)
                            <tr class="hover:bg-slate-50/60 transition-colors">
                                <td class="py-3 px-4 font-semibold text-[#1F3864]">
                                    {{ $detail->sparepart?->nama ?? '—' }}
                                    @include('pesanan.label-persetujuan', ['detail' => $detail])
                                </td>
                                <td class="py-3 px-4 text-slate-600 text-xs">{{ $detail->sparepart?->satuan }}</td>
                                <td class="py-3 px-4 text-center text-slate-700">{{ $detail->jumlah }}</td>
                                <td class="py-3 px-4 text-right text-slate-700">
                                    Rp {{ number_format((float) $detail->harga, 0, ',', '.') }}
                                </td>
                                <td class="py-3 px-4 text-right font-bold text-slate-800">
                                    Rp {{ number_format((float) $detail->subtotal, 0, ',', '.') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-slate-50/75 border-t border-slate-200">
                            <td colspan="4" class="py-3 px-4 text-right text-xs font-bold text-slate-500 uppercase">
                                Subtotal Sparepart
                            </td>
                            <td class="py-3 px-4 text-right font-extrabold text-[#1F3864]">
                                Rp {{ number_format($subtotalSparepart, 0, ',', '.') }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </div>

    @if ($pesanan->hari_inap > 0)
        <div class="px-5 py-3 flex justify-between"><span>Biaya inap {{ $pesanan->hari_inap }} hari</span><strong>Rp {{ number_format((float) $pesanan->denda_inap, 0, ',', '.') }}</strong></div>
    @endif

    {{-- Total akhir, dibaca dari kolom pesanan, tidak dihitung ulang --}}
    <div class="px-5 sm:px-6 py-5 bg-[#1F3864]/5 border-t border-[#1F3864]/10 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Total Biaya Servis</p>
            <p class="text-[11px] text-slate-500 mt-0.5">
                Nilai final tersimpan pada pesanan.
            </p>
        </div>
        <p class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">
            Rp {{ number_format((float) $pesanan->total_biaya, 0, ',', '.') }}
        </p>
    </div>

    {{-- Status pembayaran: dicatat admin saat pelanggan membayar di bengkel --}}
    <div class="px-5 sm:px-6 py-4 border-t border-slate-100 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Status Pembayaran</p>
            @if ($pesanan->pembayaran?->sudahLunas())
                <span
                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-emerald-50 text-emerald-700 border-emerald-200">
                    Lunas · {{ $pesanan->pembayaran->metode?->nama_metode ?? 'Metode tidak diketahui' }}
                    · Rp {{ number_format((float) $pesanan->pembayaran->jumlah, 0, ',', '.') }}
                    @if ($pesanan->pembayaran->waktu_bayar)
                        · {{ \App\Support\WaktuBisnis::tampil($pesanan->pembayaran->waktu_bayar)->translatedFormat('d M Y, H:i') }}
                    @endif
                </span>
            @elseif ($pesanan->status === \App\Models\Pesanan::STATUS_SELESAI)
                <span
                    class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold border bg-amber-50 text-amber-800 border-amber-200">
                    Belum dibayar
                </span>
            @else
                <span class="text-xs text-slate-400 italic">Pembayaran dicatat setelah servis selesai.</span>
            @endif
        </div>

        @if ($bolehCatatBayar)
            <form id="form-catat-pembayaran" action="{{ route('admin.pesanan.pembayaran.store', $pesanan) }}"
                method="post" class="bg-slate-50/75 border border-slate-200 rounded-xl p-4 space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label for="bayar-id-metode" class="block text-xs font-semibold text-slate-600 mb-1.5">Metode</label>
                        <select id="bayar-id-metode" name="id_metode" required
                            class="w-full text-xs sm:text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] font-semibold shadow-sm">
                            <option value="">Pilih Metode</option>
                            @foreach ($daftarMetodeBayar as $metode)
                                <option value="{{ $metode->id_metode }}">{{ $metode->nama_metode }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="bayar-catatan" class="block text-xs font-semibold text-slate-600 mb-1.5">Catatan (opsional)</label>
                        <input type="text" id="bayar-catatan" name="catatan" maxlength="255"
                            class="w-full text-xs sm:text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] shadow-sm">
                    </div>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <p class="text-[11px] text-slate-500 leading-relaxed">
                        Dicatat lunas sebesar total biaya Rp {{ number_format((float) $pesanan->total_biaya, 0, ',', '.') }}.
                    </p>
                    <button type="submit"
                        class="px-4 py-2.5 rounded-xl bg-[#1F3864] hover:bg-[#152747] text-white font-bold text-xs sm:text-sm transition-all shadow-md hover:shadow-lg cursor-pointer shrink-0">
                        Catat Pembayaran
                    </button>
                </div>
            </form>
        @endif

        {{-- Koreksi: catatan pembayaran yang salah dibatalkan dengan alasan, lalu dicatat ulang --}}
        @if ($pesanan->pembayaran?->sudahLunas())
            @can('kelola-panel')
                <details class="group">
                    <summary class="text-xs font-semibold text-slate-500 hover:text-rose-700 cursor-pointer select-none">
                        Salah catat? Batalkan pembayaran
                    </summary>
                    <form id="form-batal-pembayaran" action="{{ route('admin.pesanan.pembayaran.destroy', $pesanan) }}"
                        data-method="delete" method="post"
                        class="mt-2 bg-slate-50/75 border border-slate-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-end gap-3">
                        @csrf
                        <div class="flex-1">
                            <label for="batal-bayar-alasan" class="block text-xs font-semibold text-slate-600 mb-1.5">Alasan pembatalan</label>
                            <input type="text" id="batal-bayar-alasan" name="alasan" required minlength="5" maxlength="255"
                                placeholder="Contoh: salah pilih metode, pelanggan bayar transfer"
                                class="w-full text-xs sm:text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] shadow-sm">
                        </div>
                        <button type="submit"
                            class="px-4 py-2.5 rounded-xl bg-white hover:bg-rose-50 text-rose-700 border border-rose-200 font-bold text-xs sm:text-sm transition-all shadow-sm cursor-pointer shrink-0">
                            Batalkan Pembayaran
                        </button>
                    </form>
                </details>
            @endcan
        @endif
    </div>
</section>
