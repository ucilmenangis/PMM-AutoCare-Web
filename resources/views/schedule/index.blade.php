<x-layout-admin title="Manajemen Jadwal Booking"
    description="Manajemen Slot & Jadwal Servis Admin PMM AutoCare"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    @include('schedule.page-header')

    @include('schedule.ringkasan-slot')

    @include('schedule.tabel-slot')

    <x-slot:modal>
        @include('schedule.modal-edit-slot')
    </x-slot:modal>

</x-layout-admin>
