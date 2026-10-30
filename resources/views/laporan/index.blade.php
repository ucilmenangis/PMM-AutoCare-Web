<x-layout-admin title="Laporan Bengkel — PMM AutoCare"
    description="Laporan owner PMM AutoCare - rekap transaksi, produktivitas, dan rasio non-tunai"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <x-slot:info>
        <x-sidebar-info judul="Laporan Hanya Membaca">
            Pendapatan dihitung dari pembayaran yang dicatat lunas, pada tanggal bayarnya.
            Pesanan yang belum dibayar, ditolak, atau dibatalkan tidak menambah pendapatan.
        </x-sidebar-info>
    </x-slot:info>

    {{-- Header Halaman --}}
    <header id="header-laporan"
        class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">
                Laporan Bengkel
            </h1>
            <p class="text-slate-500 text-sm mt-1">
                Rekap transaksi, produktivitas mekanik, dan cara bayar pelanggan
                untuk periode {{ $rentang['label'] }}.
            </p>
        </div>
    </header>

    @include('laporan.filter-laporan')
    @include('laporan.ringkasan-laporan')
    @include('laporan.tabel-laporan')

</x-layout-admin>
