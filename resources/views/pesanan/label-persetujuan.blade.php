{{-- Status persetujuan jasa atau sparepart tambahan, dengan batas jawab dan alasannya. --}}
@if ($detail->status_persetujuan === \App\Models\DetailSparepart::PERSETUJUAN_MENUNGGU)
    <span class="ml-1.5 inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">Menunggu persetujuan</span>
    @if ($detail->batas_jawab_at)
        <span class="block text-[11px] font-normal text-slate-500 mt-0.5">
            Otomatis ditolak pukul {{ \App\Support\WaktuBisnis::tampil($detail->batas_jawab_at)->format('H:i') }} WIB bila tidak dijawab
        </span>
    @endif
@elseif ($detail->status_persetujuan === \App\Models\DetailSparepart::PERSETUJUAN_DITOLAK)
    <span class="ml-1.5 inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
        {{ $detail->ditolak_otomatis ? 'Ditolak otomatis (tidak dijawab)' : 'Ditolak pelanggan' }}
    </span>
@endif
@if ($detail->alasan)
    <span class="block text-[11px] font-normal text-slate-500 mt-0.5">Alasan: {{ $detail->alasan }}</span>
@endif
