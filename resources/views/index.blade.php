<x-layout-admin title="Dashboard Admin" description="Dashboard Admin PMM AutoCare"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <x-slot:info>
        <x-sidebar-info judul="Status Bengkel Aktif">
            PMM AutoCare beroperasi normal. {{ $jumlahBertugas ?? 0 }} dari
            {{ $jumlahMekanik ?? 0 }} mekanik sedang bertugas.
        </x-sidebar-info>
    </x-slot:info>

    @include('dashboard.page-header')

    @include('dashboard.ringkasan')

    @include('dashboard.jadwal-booking')

    @include('dashboard.pesanan-masuk')

    @include('dashboard.penugasan-mekanik')

    <x-slot:modal>
        @include('dashboard.modal-proses')
    </x-slot:modal>

</x-layout-admin>
