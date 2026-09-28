<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Buat Pesanan Servis PMM AutoCare">
    {{-- Token CSRF untuk permintaan fetch dari resources/js/app.js --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Buat Pesanan · PMM AutoCare</title>
    {{-- Ikon tab browser memakai logo resmi. --}}
    <link rel="icon" type="image/png" href="{{ asset('assets/image/logo-pmm-autocare.png') }}">

    <!-- Google Font: Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400;1,600&display=swap"
        rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body
    class="bg-slate-50 text-slate-800 antialiased font-sans min-h-screen flex flex-col selection:bg-[#E5A919]/30 selection:text-[#1F3864]">

    @include('dashboard.header')

    <div class="max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 flex-1 flex flex-col lg:flex-row gap-6">

        <x-sidebar :jumlah-menunggu="$jumlahMenunggu ?? 0">
            <x-sidebar-filter-status />

            <x-slot:info>
                <x-sidebar-info judul="Pesanan dari Bengkel">
                    Untuk pelanggan yang memesan lewat telepon atau datang langsung. Pesanan masuk sebagai Menunggu, lalu diproses seperti pesanan dari aplikasi.
                </x-sidebar-info>
            </x-slot:info>
        </x-sidebar>

        <main id="main-content" class="flex-1 space-y-6 min-w-0">

            <header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 space-y-2">
                <a href="{{ route('admin.pesanan.index') }}"
                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-[#1F3864] transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                    Kembali ke daftar pesanan
                </a>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">Buat Pesanan Servis</h1>
                <p class="text-slate-500 text-sm">Pilih pelanggan terdaftar beserta mobilnya, lalu tentukan jadwal dan layanan.</p>
            </header>

            @include('pesanan.form-pesanan', ['aksiUrl' => route('admin.pesanan.store')])

        </main>

    </div>

    @include('popup.alert')

    @include('dashboard.footer')

</body>

</html>
