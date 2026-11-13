{{-- Pelacak lima langkah pesanan (dipesan sampai lunas), sama dengan pelacak di aplikasi. --}}
@php
    $aktif = collect($pelacak['langkah'])->keys()->filter(fn ($i) => $pelacak['langkah'][$i]['keadaan'] !== 'belum')->last() ?? 0;
    $nada = match ($pelacak['nada']) {
        'menunggu' => 'bg-amber-50 text-amber-800 border-amber-200',
        'berhasil' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'gagal' => 'bg-rose-50 text-rose-700 border-rose-200',
        default => 'bg-blue-50 text-blue-700 border-blue-200',
    };
    $jumlah = count($pelacak['langkah']);
@endphp

<div class="border-t border-slate-100 pt-5 space-y-4">
    <ol class="grid grid-cols-5" aria-label="Langkah {{ $aktif + 1 }} dari {{ $jumlah }}: {{ $pelacak['langkah'][$aktif]['label'] }}">
        @foreach ($pelacak['langkah'] as $i => $langkah)
            @php
                $k = $langkah['keadaan'];
                $nyala = $k !== 'belum';
                $berikutnyaNyala = $i + 1 < $jumlah && $pelacak['langkah'][$i + 1]['keadaan'] !== 'belum';
            @endphp
            <li class="flex flex-col items-center text-center" @if ($i === $aktif) aria-current="step" @endif>
                <div class="flex items-center w-full h-10">
                    <span class="flex-1 h-[3px] {{ $i === 0 ? '' : ($nyala ? 'bg-[#1F3864]' : 'bg-slate-200') }}"></span>
                    @if ($k === 'selesai')
                        <span class="w-8 h-8 rounded-full bg-[#1F3864] text-white flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                        </span>
                    @elseif ($k === 'berhenti')
                        <span class="w-10 h-10 rounded-full bg-rose-700 text-white flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 18L18 6M6 6l12 12"></path></svg>
                        </span>
                    @elseif ($k === 'sekarang')
                        <span class="w-10 h-10 rounded-full bg-[#1F3864] text-white ring-4 ring-blue-100 flex items-center justify-center shrink-0 text-sm font-extrabold">{{ $i + 1 }}</span>
                    @else
                        <span class="w-8 h-8 rounded-full bg-white border-2 border-slate-200 text-slate-400 flex items-center justify-center shrink-0 text-xs font-bold">{{ $i + 1 }}</span>
                    @endif
                    <span class="flex-1 h-[3px] {{ $i === $jumlah - 1 ? '' : ($berikutnyaNyala ? 'bg-[#1F3864]' : 'bg-slate-200') }}"></span>
                </div>
                <span class="mt-2 text-sm {{ match ($k) {
                    'berhenti' => 'font-extrabold text-rose-700',
                    'sekarang' => 'font-extrabold text-[#1F3864]',
                    'selesai' => 'font-semibold text-slate-800',
                    default => 'font-medium text-slate-400',
                } }}">{{ $langkah['label'] }}</span>
                @if ($langkah['waktu'])
                    <span class="text-xs text-slate-500 mt-0.5">{{ $langkah['waktu'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>

    <p class="rounded-xl border px-4 py-2.5 text-sm font-semibold {{ $nada }}">{{ $pelacak['keterangan'] }}</p>
</div>
