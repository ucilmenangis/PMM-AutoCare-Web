<x-layout-admin title="Laporan Bengkel | PMM AutoCare"
    description="Laporan owner PMM AutoCare - rekap transaksi, produktivitas, dan rasio non-tunai"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <header id="header-laporan"
        class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">
                Laporan Bengkel
            </h1>
            <p class="text-slate-500 text-sm mt-1">
                Rekap transaksi, produktivitas mekanik, dan cara bayar periode {{ $rentang['label'] }}.
            </p>
        </div>
    </header>

    @include('laporan.filter-laporan')
    @include('laporan.ringkasan-laporan')
    @include('laporan.grafik-laporan')
    @include('laporan.tabel-laporan')
    @include('laporan.stok-laporan')
    @include('laporan.pembelian-laporan')
    @include('laporan.kinerja-laporan')

</x-layout-admin>
