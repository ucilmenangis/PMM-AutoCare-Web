<x-layout-admin title="Manajemen Pesanan" description="Manajemen Pesanan Servis Admin PMM AutoCare"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <x-slot:extra>
        <x-sidebar-filter-status :jumlah-per-status="$jumlahPerStatus" :aktif="$status" />
    </x-slot:extra>

    <x-slot:info>
        <x-sidebar-info judul="Alur Pesanan">
            Menunggu → Diterima → Dikerjakan → Selesai. Setiap perubahan dikirim ke aplikasi mobile pelanggan.
        </x-sidebar-info>
    </x-slot:info>

    {{-- Header Halaman + Filter --}}
    @include('pesanan.page-header')

    {{-- Tabel Daftar Pesanan --}}
    @include('pesanan.tabel-pesanan')

    <x-slot:modal>
        @include('dashboard.modal-proses')
    </x-slot:modal>

</x-layout-admin>
