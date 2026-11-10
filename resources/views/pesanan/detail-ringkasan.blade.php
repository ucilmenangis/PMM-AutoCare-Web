@php
    $mobil = $pesanan->kendaraan();
    $slot = $pesanan->slot;
    $pelanggan = $pesanan->pelanggan;
@endphp

<section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-5 sm:p-6 space-y-4"
    aria-labelledby="judul-ringkasan-detail">
    <header class="border-b border-slate-100 pb-4">
        <h2 id="judul-ringkasan-detail" class="text-lg font-bold text-[#1F3864]">Data Pelanggan &amp; Kendaraan</h2>
        <p class="text-xs text-slate-500 mt-0.5">Informasi pemesan dan jadwal servis yang dipilih</p>
    </header>

    <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5 text-sm">
        <div class="space-y-1">
            <dt class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Nama Pelanggan</dt>
            <dd class="text-slate-800 font-bold">{{ $pelanggan?->nama ?? '—' }}</dd>
            @if ($pelanggan?->no_hp)
                <dd class="text-xs text-slate-500">{{ $pelanggan->no_hp }}</dd>
            @endif
            @if ($pelanggan?->user?->email)
                <dd class="text-xs text-slate-500 break-all">{{ $pelanggan->user->email }}</dd>
            @endif
        </div>

        <div class="space-y-1 sm:col-span-2">
            <dt class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Alamat</dt>
            <dd class="text-slate-700 leading-relaxed">{{ $pelanggan?->alamat ?? '—' }}</dd>
        </div>

        <div class="space-y-1">
            <dt class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Kendaraan</dt>
            @if ($mobil)
                <dd class="text-slate-800 font-bold">{{ $mobil->merk }} {{ $mobil->tipe }}</dd>
                <dd class="text-sm">
                    <span class="font-mono font-bold text-[#1F3864]">{{ $mobil->plat_nomor }}</span>
                    <span class="text-slate-500">· {{ $mobil->tahun }}</span>
                </dd>
            @else
                <dd class="text-slate-400 italic">Data mobil tidak tersedia</dd>
            @endif
        </div>

        <div class="space-y-1">
            <dt class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Slot Servis</dt>
            @if ($slot)
                <dd class="text-slate-800 font-semibold">{{ $slot->tanggal->translatedFormat('l, d F Y') }}</dd>
                <dd class="text-sm font-mono text-[#1F3864]">
                    {{ substr($slot->jam_mulai, 0, 5) }}–{{ substr($slot->jam_selesai, 0, 5) }}
                </dd>
                <dd class="text-xs text-slate-500">
                    Kuota terpakai: {{ $slot->terisi }}/{{ $slot->kapasitas }}
                </dd>
            @else
                <dd class="text-slate-500 italic">Walk-in (datang langsung tanpa slot)</dd>
            @endif
        </div>

        <div class="space-y-1">
            <dt class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Kanal Pemesanan</dt>
            <dd class="text-slate-700 font-medium">{{ ucfirst($pesanan->kanal_pesan) }}</dd>
            <dd class="text-xs text-slate-500">Total: Rp
                {{ number_format((float) $pesanan->total_biaya, 0, ',', '.') }}</dd>
        </div>

        <div class="space-y-1 sm:col-span-2 lg:col-span-3 pt-3 border-t border-slate-100">
            <dt class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Keluhan Pelanggan</dt>
            <dd class="text-slate-700 leading-relaxed">{{ $pesanan->keluhan }}</dd>
        </div>
    </dl>
</section>
