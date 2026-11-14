<x-layout-admin title="Buat Pesanan · PMM AutoCare"
    description="Buat Pesanan Servis PMM AutoCare" :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <x-slot:extra>
        <x-sidebar-filter-status />
    </x-slot:extra>

    <header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 space-y-2">
        <a href="{{ route('admin.pesanan.index') }}"
            class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-[#1F3864] transition-colors">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
            </svg>
            Kembali ke daftar pesanan
        </a>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">Buat Pesanan Servis</h1>
        <p class="text-slate-500 text-sm">Pilih pelanggan terdaftar beserta mobilnya, lalu tentukan jadwal dan layanan.</p>
    </header>

    @include('pesanan.form-pesanan', ['aksiUrl' => route('admin.pesanan.store')])

</x-layout-admin>
