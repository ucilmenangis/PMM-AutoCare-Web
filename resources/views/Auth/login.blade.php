<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Masuk Panel Admin PMM AutoCare - Sistem Informasi Pelayanan dan Penjadwalan Servis Mobil">
    <title>Masuk Panel Admin — PMM AutoCare</title>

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

    <main class="flex-1 flex items-center justify-center px-4 py-12">
        <div class="w-full max-w-md space-y-6">

            {{-- Identitas Bengkel --}}
            <div class="text-center space-y-3">
                <div
                    class="w-16 h-16 mx-auto rounded-2xl bg-[#1F3864] flex items-center justify-center shadow-lg shadow-[#1F3864]/20">
                    <span class="text-[#E5A919] font-extrabold text-lg tracking-tight">PMM</span>
                </div>
                <div>
                    <h1 class="text-2xl font-extrabold text-[#1F3864] tracking-tight">Panel Admin</h1>
                    <p class="text-sm text-slate-500 mt-1">Bengkel PMM Auto Care</p>
                </div>
            </div>

            {{-- Kartu Form Login --}}
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-6 sm:p-8 space-y-5">

                <div class="space-y-1">
                    <h2 class="text-lg font-bold text-[#1F3864]">Masuk ke Akun Anda</h2>
                    <p class="text-xs text-slate-500">
                        Khusus Admin &amp; Pemilik Bengkel. Pelanggan menggunakan aplikasi mobile.
                    </p>
                </div>

                {{-- Pesan sukses (mis. setelah logout) --}}
                @if (session('sukses'))
                    <div class="flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5"
                        role="status">
                        <svg class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <p class="text-sm text-emerald-800">{{ session('sukses') }}</p>
                    </div>
                @endif

                {{-- Pesan kesalahan autentikasi --}}
                @if ($errors->has('email'))
                    <div class="flex items-start gap-2.5 rounded-xl border border-red-200 bg-red-50 p-3.5" role="alert">
                        <svg class="w-5 h-5 text-red-600 shrink-0 mt-0.5" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <p class="text-sm text-red-800">{{ $errors->first('email') }}</p>
                    </div>
                @endif

                <form action="{{ route('auth.login.attempt') }}" method="post" class="space-y-4">
                    @csrf

                    <div class="space-y-1.5">
                        <label for="email" class="block text-xs font-bold uppercase tracking-wider text-slate-500">
                            Email
                        </label>
                        <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus
                            autocomplete="username" placeholder="admin@pmm-auto.test"
                            class="w-full text-sm bg-slate-50 border @error('email') border-red-300 @else border-slate-300 @enderror rounded-xl p-3 text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white transition-all">
                    </div>

                    <div class="space-y-1.5">
                        <label for="password" class="block text-xs font-bold uppercase tracking-wider text-slate-500">
                            Password
                        </label>
                        <input type="password" id="password" name="password" required autocomplete="current-password"
                            placeholder="••••••••"
                            class="w-full text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white transition-all">
                    </div>

                    <label class="flex items-center gap-2.5 cursor-pointer select-none">
                        <input type="checkbox" name="remember" value="1"
                            class="w-4 h-4 rounded border-slate-300 text-[#1F3864] focus:ring-[#1F3864] cursor-pointer">
                        <span class="text-sm text-slate-600">Ingat saya di perangkat ini</span>
                    </label>

                    <button type="submit"
                        class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 bg-[#1F3864] text-white font-bold text-sm rounded-xl hover:bg-[#152747] focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#1F3864] transition-all shadow-md hover:shadow-lg cursor-pointer">
                        <svg class="w-4 h-4 text-[#E5A919]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1">
                            </path>
                        </svg>
                        <span>Masuk Panel Admin</span>
                    </button>
                </form>
            </div>

            {{-- Kredensial Demo --}}
            <div class="bg-[#1F3864]/5 border border-[#1F3864]/15 rounded-2xl p-4 space-y-2">
                <p class="text-xs font-bold uppercase tracking-wider text-[#1F3864]">Akun Demo</p>
                <dl class="text-xs text-slate-600 space-y-1">
                    <div class="flex justify-between gap-3">
                        <dt>Admin</dt>
                        <dd class="font-mono text-slate-800">admin@pmm-auto.test / password</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt>Pemilik</dt>
                        <dd class="font-mono text-slate-800">pemilik@pmm-auto.test / password</dd>
                    </div>
                </dl>
                <p class="text-[11px] text-slate-500 pt-1 border-t border-[#1F3864]/10">
                    Akun pelanggan (mis. <span class="font-mono">budi@example.com</span>) hanya dapat masuk
                    melalui aplikasi mobile.
                </p>
            </div>

        </div>
    </main>

</body>

</html>
