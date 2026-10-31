<x-layout-admin :title="'Ubah ' . $pesanan->kode_pesanan . ' · PMM AutoCare'"
    description="Ubah Pesanan Servis PMM AutoCare" :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <x-slot:info>
        <x-sidebar-info judul="Ubah Pesanan">
            Hanya pesanan berstatus Menunggu atau Diterima yang dapat diubah. Pelanggan menerima notifikasi setelah perubahan disimpan.
        </x-sidebar-info>
    </x-slot:info>

    <header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 space-y-2">
        <a href="{{ route('admin.pesanan.show', $pesanan) }}"
            class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-[#1F3864] transition-colors">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
            </svg>
            Kembali ke detail pesanan
        </a>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">
            Ubah {{ $pesanan->kode_pesanan }}
        </h1>
        <p class="text-slate-500 text-sm">Status saat ini: <span class="font-semibold text-slate-700">{{ ucfirst($pesanan->status) }}</span></p>
    </header>

    @include('pesanan.form-pesanan', ['aksiUrl' => route('admin.pesanan.update', $pesanan)])

</x-layout-admin>
