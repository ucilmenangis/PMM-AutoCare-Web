<section id="ringkasan-laporan" class="space-y-4">
    <ul class="kartu-statistik grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 list-none p-0 m-0">

        <li class="kartu bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 hover:shadow-md hover:border-[#1F3864]/30 transition-all duration-200">
            <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Pesanan Masuk</h3>
            <p class="angka text-2xl font-extrabold text-[#1F3864] tracking-tight mt-2">
                {{ $transaksi['ringkasan']['total_pesanan'] }} Pesanan
            </p>
            <span class="text-xs text-slate-500 mt-1 block">
                Status saat ini: {{ $transaksi['ringkasan']['pesanan_selesai'] }} selesai,
                {{ $transaksi['ringkasan']['pesanan_batal'] }} ditolak/dibatalkan
            </span>
        </li>

        <li class="kartu bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 hover:shadow-md hover:border-emerald-500/30 transition-all duration-200">
            <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Pendapatan Servis</h3>
            <p class="angka text-2xl font-extrabold text-emerald-600 tracking-tight mt-2">
                Rp {{ number_format($transaksi['ringkasan']['total_pendapatan'], 0, ',', '.') }}
            </p>
            <span class="text-xs text-emerald-700 font-medium mt-1 block">
                Dari {{ $rasioNonTunai['ringkasan']['total_transaksi'] }} pembayaran lunas, menurut tanggal bayar
            </span>
        </li>

        <li class="kartu bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 hover:shadow-md hover:border-indigo-500/30 transition-all duration-200">
            <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Mulai Dikerjakan</h3>
            <p class="angka text-2xl font-extrabold text-indigo-600 tracking-tight mt-2">
                {{ $produktivitas['ringkasan']['total_pengerjaan'] }} Pesanan
            </p>
            <span class="text-xs text-slate-500 mt-1 block">
                {{ $produktivitas['ringkasan']['pengerjaan_selesai'] }} sudah selesai; satu mobil dihitung satu walau dikerjakan tim
            </span>
        </li>

        <li class="kartu bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 hover:shadow-md hover:border-[#E5A919]/50 transition-all duration-200">
            <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Rasio Non-Tunai</h3>
            <p class="angka text-2xl font-extrabold text-[#E5A919] tracking-tight mt-2">
                {{ $rasioNonTunai['ringkasan']['rasio_non_tunai'] }}%
            </p>
            <span class="text-xs text-amber-700 font-medium mt-1 block">
                {{ $rasioNonTunai['ringkasan']['transaksi_non_tunai'] }} dari
                {{ $rasioNonTunai['ringkasan']['total_transaksi'] }} transaksi lunas
            </span>
        </li>
    </ul>

    <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
        <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3">
            Pesanan per Status
        </h3>
        <div class="flex flex-wrap gap-2">
            @foreach ($transaksi['ringkasan']['pesanan_per_status'] as $status => $jumlah)
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-slate-50 text-slate-700 border-slate-200">
                    {{ \App\Support\StatusWarna::label($status) }}
                    <strong class="text-[#1F3864]">{{ $jumlah }}</strong>
                </span>
            @endforeach
            @if ($transaksi['ringkasan']['pesanan_selesai_dengan_catatan'] > 0)
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-amber-50 text-amber-800 border-amber-200">
                    Selesai dengan Catatan
                    <strong class="text-[#1F3864]">{{ $transaksi['ringkasan']['pesanan_selesai_dengan_catatan'] }}</strong>
                </span>
            @endif
            @if (($transaksi['ringkasan']['jumlah_garansi'] ?? 0) > 0)
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-sky-50 text-sky-800 border-sky-200">
                    Garansi
                    <strong class="text-[#1F3864]">{{ $transaksi['ringkasan']['jumlah_garansi'] }}</strong>
                </span>
            @endif
            @if (($transaksi['ringkasan']['jumlah_bukan_garansi'] ?? 0) > 0)
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-rose-50 text-rose-700 border-rose-200">
                    Bukan Garansi
                    <strong class="text-[#1F3864]">{{ $transaksi['ringkasan']['jumlah_bukan_garansi'] }}</strong>
                </span>
            @endif
        </div>
    </div>
</section>
