<x-layout-admin title="Manajemen Pesanan" description="Manajemen Pesanan Servis Admin PMM AutoCare"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <x-slot:extra>
        <x-sidebar-filter-status :jumlah-per-status="$jumlahPerStatus" :aktif="$status" />
    </x-slot:extra>

    @include('pesanan.page-header')

    @include('pesanan.tabel-pesanan')

    <x-slot:modal>
        @include('dashboard.modal-proses')
    </x-slot:modal>

</x-layout-admin>
