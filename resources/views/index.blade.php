<x-layout-admin title="Dashboard Admin" description="Dashboard Admin PMM AutoCare"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <x-slot:info>
        @php($sekarang = \App\Support\WaktuBisnis::sekarang())
        <x-sidebar-info judul="Waktu Server">
            {{ $sekarang->translatedFormat('l, j F Y, H:i') }} WIB
        </x-sidebar-info>
    </x-slot:info>

    @include('dashboard.page-header')

    @include('dashboard.perlu-tindakan')

    @include('dashboard.ringkasan')

    @include('dashboard.grafik')

    @include('dashboard.jadwal-booking')

    @include('dashboard.pesanan-masuk')

    @include('dashboard.penugasan-mekanik')

    <x-slot:modal>
        @include('dashboard.modal-proses')
    </x-slot:modal>

</x-layout-admin>
