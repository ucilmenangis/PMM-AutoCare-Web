<x-layout-admin title="Master Pemasok | PMM AutoCare"
    description="Master pemasok sparepart PMM AutoCare"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <header
        class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">Master Pemasok</h1>
            <p class="text-slate-500 text-sm mt-1">Tempat bengkel membeli sparepart saat stok menipis.</p>
        </div>

        @can('kelola-panel')
            <button type="button" id="btn-open-tambah-pemasok"
                class="btn-open-tambah-pemasok inline-flex items-center gap-2 px-4 py-2.5 bg-[#E5A919] text-[#1F3864] text-xs sm:text-sm font-bold rounded-xl hover:bg-[#c48e0f] transition-all shadow-md hover:shadow-lg cursor-pointer shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path>
                </svg>
                <span>Tambah Pemasok</span>
            </button>
        @endcan
    </header>

    <section aria-labelledby="judul-ringkasan-pemasok">
        <h2 id="judul-ringkasan-pemasok" class="sr-only">Ringkasan pemasok</h2>
        <ul class="grid grid-cols-1 sm:grid-cols-3 gap-4 list-none p-0 m-0">
            <li class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Pemasok</h3>
                <p class="text-2xl font-extrabold text-[#1F3864] tracking-tight mt-2">{{ $ringkasan['total'] }}</p>
                <span class="text-xs text-slate-500 mt-1 block">Toko atau bengkel mitra</span>
            </li>
            <li class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Aktif</h3>
                <p class="text-2xl font-extrabold text-emerald-600 tracking-tight mt-2">{{ $ringkasan['aktif'] }}</p>
                <span class="text-xs text-slate-500 mt-1 block">Muncul di form pembelian</span>
            </li>
            <li class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Nonaktif</h3>
                <p class="text-2xl font-extrabold text-slate-500 tracking-tight mt-2">{{ $ringkasan['nonaktif'] }}</p>
                <span class="text-xs text-slate-500 mt-1 block">Riwayat pembelian tetap tersimpan</span>
            </li>
        </ul>
    </section>

    @include('pemasok.tabel-pemasok')

    <x-slot:modal>
        @can('kelola-panel')
            @include('pemasok.modal-pemasok')
        @endcan
    </x-slot:modal>
</x-layout-admin>
