<x-layout-admin title="Pelanggan | PMM AutoCare"
    description="Data akun pelanggan PMM AutoCare"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <x-slot:info>
        <x-sidebar-info judul="Akun Dibuat dari Aplikasi">
            Pelanggan mendaftar sendiri lewat aplikasi. Di sini admin melihat, mengubah, dan menghapus
            data akun. Mobil dikelola pelanggan dari aplikasi.
        </x-sidebar-info>
    </x-slot:info>

    <header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80">
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">Pelanggan</h1>
        <p class="text-slate-500 text-sm mt-1">
            Data akun pelanggan yang mendaftar lewat aplikasi. Akun yang sudah punya riwayat pesanan tidak bisa dihapus.
        </p>
    </header>

    @include('pelanggan.tabel-pelanggan')

    <x-slot:modal>
        @can('kelola-panel')
            @include('pelanggan.modal-edit-pelanggan')
        @endcan
    </x-slot:modal>

</x-layout-admin>
