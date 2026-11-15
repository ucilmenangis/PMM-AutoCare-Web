{{-- Status persetujuan item, batas jawab, dan alasan dari kedua pihak. --}}
@if ($detail->estimasiAwal())
    <span class="ml-1.5 inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-50 text-blue-700 border border-blue-200">Estimasi awal</span>
@endif
@if ($detail->status_persetujuan === \App\Models\DetailSparepart::PERSETUJUAN_MENUNGGU)
    <span class="ml-1.5 inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">Menunggu persetujuan</span>
    @if ($detail->batas_jawab_at)
        <span class="block text-[11px] font-normal text-slate-500 mt-0.5">
            @if ($detail->estimasiAwal())
                Dibatalkan otomatis bila tidak dijawab sampai
                {{ \App\Support\WaktuBisnis::tampil($detail->batas_jawab_at)->translatedFormat('j M Y, H:i') }} WIB
            @else
                Otomatis ditolak pukul {{ \App\Support\WaktuBisnis::tampil($detail->batas_jawab_at)->format('H:i') }} WIB bila tidak dijawab
            @endif
        </span>
    @endif
@elseif ($detail->status_persetujuan === \App\Models\DetailSparepart::PERSETUJUAN_DITOLAK)
    <span class="ml-1.5 inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
        {{ $detail->ditolak_otomatis ? 'Ditolak otomatis (tidak dijawab)' : 'Ditolak pelanggan' }}
    </span>
@endif
@if ($detail->alasan)
    <span class="block text-[11px] font-normal text-slate-500 mt-0.5">Catatan bengkel: {{ $detail->alasan }}</span>
@endif
@if ($detail->alasan_pelanggan)
    <span class="block text-[11px] font-normal text-rose-700 mt-0.5">Alasan pelanggan: {{ $detail->alasan_pelanggan }}</span>
@endif
