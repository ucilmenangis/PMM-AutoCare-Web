<x-layout-admin title="Manajemen Jadwal Booking"
    description="Manajemen Slot & Jadwal Servis Admin PMM AutoCare"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <x-slot:info>
        <x-sidebar-info judul="Status Slot System">
            Slot jadwal dibuat otomatis system tiap 00:00 WIB dari system dan
            admin hanya mengatur kuota & jam, serta membuka-menutup slot.
        </x-sidebar-info>
    </x-slot:info>

    {{-- Header Halaman Manajemen Slot --}}
    @include('schedule.page-header')

    {{-- Ringkasan Statistik Slot --}}
    @include('schedule.ringkasan-slot')

    {{-- Tabel Manajemen & Pengaturan Slot --}}
    @include('schedule.tabel-slot')

    <x-slot:modal>
        @include('schedule.modal-edit-slot')
    </x-slot:modal>

</x-layout-admin>
