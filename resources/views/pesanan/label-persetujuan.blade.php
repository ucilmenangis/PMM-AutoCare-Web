{{-- Status persetujuan item, batas jawab, dan alasan dari kedua pihak. --}}
@if ($detail->ditanggung_bengkel)
    <span class="ml-1.5 inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Ditanggung bengkel</span>
    @if ($detail->alasan_ditanggung)
        <span class="block text-[11px] font-normal text-emerald-700 mt-0.5">Alasan ditanggung: {{ $detail->alasan_ditanggung }}</span>
    @endif
@endif
@if ($detail->kerusakan_lain ?? false)
    <span class="ml-1.5 inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-orange-50 text-orange-700 border border-orange-200">Kerusakan lain</span>
@endif
@if ($detail->estimasiAwal())
    <span class="ml-1.5 inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-50 text-blue-700 border border-blue-200">Estimasi awal</span>
@endif
@if ($detail->status_persetujuan === \App\Models\DetailSparepart::PERSETUJUAN_MENUNGGU)
    <span class="ml-1.5 inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">Menunggu persetujuan</span>
    @if ($detail->estimasiAwal() && $detail->batas_jawab_at)
        <span class="block text-[11px] font-normal text-slate-500 mt-0.5">
            Dibatalkan otomatis bila tidak dijawab sampai
            {{ \App\Support\WaktuBisnis::tampil($detail->batas_jawab_at)->translatedFormat('j M Y, H:i') }} WIB
        </span>
    @elseif (! $detail->estimasiAwal())
        <span class="block text-[11px] font-normal text-slate-500 mt-0.5">Ditahan sampai pelanggan menjawab. Hubungi pelanggan bila belum dijawab.</span>
    @endif
    @if (($formJawaban ?? false) && in_array($detail->pesanan?->status, [\App\Models\Pesanan::STATUS_DITERIMA, \App\Models\Pesanan::STATUS_DIKERJAKAN], true))
        @can('kelola-panel')
            @php
                $ruteJawaban = $detail instanceof \App\Models\DetailLayanan
                    ? route('admin.pesanan.layanan.jawaban', [$detail->id_pesanan, $detail->id_detail])
                    : route('admin.pesanan.sparepart.jawaban', [$detail->id_pesanan, $detail->id_detail]);
            @endphp
            <details class="mt-1.5 font-normal">
                <summary class="text-[11px] font-semibold text-[#1F3864] cursor-pointer select-none">Catat jawaban dari telepon</summary>
                <form class="form-jawaban-persetujuan mt-2 flex flex-col gap-2 rounded-xl border border-slate-200 bg-slate-50 p-3" data-url="{{ $ruteJawaban }}">
                    <div class="flex gap-4 text-xs text-slate-700">
                        <label class="inline-flex items-center gap-1.5"><input type="radio" name="setuju" value="1" required> Disetujui</label>
                        <label class="inline-flex items-center gap-1.5"><input type="radio" name="setuju" value="0" required> Ditolak</label>
                    </div>
                    <input type="text" name="alasan" maxlength="255" placeholder="Alasan bila ditolak, misalnya pelanggan tidak bisa dihubungi"
                        class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                    <button type="submit" class="self-start rounded-lg bg-[#1F3864] px-3 py-1.5 text-xs font-semibold text-white cursor-pointer">Simpan jawaban</button>
                </form>
            </details>
        @endcan
    @endif
@elseif ($detail->status_persetujuan === \App\Models\DetailSparepart::PERSETUJUAN_DITOLAK)
    <span class="ml-1.5 inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
        {{ $detail->ditolak_otomatis ? 'Ditolak otomatis (tidak dijawab)' : ($detail->dicatat_admin ? 'Ditolak lewat telepon' : 'Ditolak pelanggan') }}
    </span>
@elseif ($detail->dicatat_admin)
    <span class="ml-1.5 inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">Disetujui lewat telepon</span>
@endif
@if ($detail->alasan)
    <span class="block text-[11px] font-normal text-slate-500 mt-0.5">Catatan bengkel: {{ $detail->alasan }}</span>
@endif
@if ($detail->alasan_pelanggan)
    <span class="block text-[11px] font-normal text-rose-700 mt-0.5">Alasan pelanggan: {{ $detail->alasan_pelanggan }}</span>
@endif
