{{-- Layout panel admin: sidebar full-left, konten kanan, plus slot info/extra/modal.
     Dipakai seluruh halaman admin lewat <x-layout-admin>. --}}
@props([
    'title' => 'Dashboard Admin',
    'description' => 'Dashboard Admin PMM AutoCare',
    'jumlahMenunggu' => 0,
])
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="{{ $description }}">
    {{-- Token CSRF untuk permintaan fetch dari resources/js/app.js --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}</title>
    {{-- Ikon tab browser memakai logo resmi. --}}
    <link rel="icon" type="image/png" href="{{ asset('assets/image/logo-pmm-autocare.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Plus Jakarta Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400;1,600&display=swap"
        rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body
    class="bg-slate-50 text-slate-800 antialiased font-sans min-h-screen flex flex-col selection:bg-[#E5A919]/30 selection:text-[#1F3864]">

    @include('dashboard.header')

    <div class="flex-1 flex flex-col lg:flex-row items-stretch">

        {{-- Latar gelap saat drawer sidebar terbuka di mobile (< lg) --}}
        <div id="sidebar-overlay" hidden
            class="fixed inset-0 z-30 bg-slate-900/60 backdrop-blur-sm lg:hidden"></div>

        <x-sidebar :jumlah-menunggu="$jumlahMenunggu">
            @isset($extra)
                {{ $extra }}
            @endisset

            @isset($info)
                <x-slot:info>
                    {{ $info }}
                </x-slot:info>
            @endisset
        </x-sidebar>

        <main id="main-content" class="flex-1 min-w-0 px-4 sm:px-6 lg:px-10 py-6 space-y-6" style="margin-left: 47px;">
            {{ $slot }}
        </main>

    </div>

    @isset($modal)
        {{ $modal }}
    @endisset

    @include('popup.alert')

    @include('dashboard.footer')

</body>

</html>
