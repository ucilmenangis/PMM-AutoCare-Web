<x-layout-admin title="Master Data Sparepart | PMM AutoCare"
    description="Master Data Sparepart PMM AutoCare - Sistem Informasi Pelayanan dan Penjadwalan Servis Mobil"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <header
        class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">
                Master Data Sparepart
            </h1>
            <p class="text-slate-500 text-sm mt-1">
                Pemakaian dicatat dari halaman detail pesanan.
            </p>
        </div>

        @can('kelola-panel')
        <button type="button" id="btn-open-tambah-sparepart"
            class="inline-flex items-center gap-2 px-4 py-2.5 bg-[#E5A919] text-[#1F3864] text-xs sm:text-sm font-bold rounded-xl hover:bg-[#c48e0f] transition-all shadow-md hover:shadow-lg cursor-pointer shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path>
            </svg>
            <span>Tambah Sparepart</span>
        </button>
        @endcan
    </header>

    <section aria-labelledby="judul-ringkasan-sparepart">
        <h2 id="judul-ringkasan-sparepart" class="sr-only">Ringkasan persediaan sparepart</h2>
        <ul class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4 list-none p-0 m-0">
            <li class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Item</h3>
                <p class="text-2xl font-extrabold text-[#1F3864] tracking-tight mt-2">
                    {{ $ringkasan['total_item'] }}
                </p>
                <span class="text-xs text-slate-500 mt-1 block">Jenis sparepart terdaftar</span>
            </li>
            <li class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Nilai Modal</h3>
                <p class="text-2xl font-extrabold text-slate-700 tracking-tight mt-2">
                    Rp {{ number_format($ringkasan['nilai_modal'], 0, ',', '.') }}
                </p>
                <span class="text-xs text-slate-500 mt-1 block">Harga beli rata-rata × stok</span>
            </li>
            <li class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Nilai Jual</h3>
                <p class="text-2xl font-extrabold text-emerald-600 tracking-tight mt-2">
                    Rp {{ number_format($ringkasan['nilai_persediaan'], 0, ',', '.') }}
                </p>
                <span class="text-xs text-slate-500 mt-1 block">Harga jual × stok tersedia</span>
            </li>
            <li class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Stok Menipis</h3>
                <p class="text-2xl font-extrabold text-[#E5A919] tracking-tight mt-2">
                    {{ $ringkasan['stok_menipis'] }}
                </p>
                <span class="text-xs text-slate-500 mt-1 block">Mencapai stok minimal</span>
            </li>
            <li class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80">
                <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Stok Habis</h3>
                <p class="text-2xl font-extrabold text-rose-600 tracking-tight mt-2">
                    {{ $ringkasan['stok_habis'] }}
                </p>
                <span class="text-xs text-slate-500 mt-1 block">Perlu segera dipesan ulang</span>
            </li>
        </ul>
    </section>

    @include('sparepart.tabel-sparepart')

    <x-slot:modal>
        @include('sparepart.modal-tambah-sparepart')
        @include('sparepart.modal-edit-sparepart')
    </x-slot:modal>

</x-layout-admin>
