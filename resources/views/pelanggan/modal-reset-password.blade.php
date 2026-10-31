<!-- ================== MODAL RESET PASSWORD PELANGGAN ================== -->
<div id="modal-reset-password"
    class="fixed inset-0 m-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm transition-all duration-200 hidden opacity-0"
    aria-labelledby="modal-reset-password-title" role="dialog" aria-modal="true">
    <div id="modal-reset-password-card"
        class="bg-white w-full max-w-md rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all duration-200 scale-95">
        <div class="bg-[#1F3864] text-white px-6 py-4">
            <h3 id="modal-reset-password-title" class="font-bold text-base tracking-tight">Reset Password Pelanggan</h3>
            <p class="text-xs text-slate-300" id="reset-password-nama">Pelanggan</p>
        </div>

        {{-- Tahap 1: konfirmasi --}}
        <div id="reset-password-konfirmasi" class="p-6 space-y-4">
            <p class="text-sm text-slate-700 leading-relaxed">
                Pastikan yang meminta adalah pemilik akun (cocokkan nama dan no HP). Password lama tidak berlaku lagi
                dan pelanggan akan keluar dari semua HP yang sedang masuk.
            </p>
            <div class="flex justify-end gap-2">
                <button type="button"
                    class="btn-tutup-reset-password px-4 py-2.5 rounded-xl border border-slate-300 text-sm font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                    Batal
                </button>
                <button type="button" id="btn-buat-password-sementara"
                    class="px-4 py-2.5 rounded-xl bg-[#1F3864] text-white text-sm font-bold hover:bg-[#152747] cursor-pointer">
                    Buat Password Sementara
                </button>
            </div>
        </div>

        {{-- Tahap 2: hasil, tetap terbuka sampai admin menutup --}}
        <div id="reset-password-hasil" class="hidden p-6 space-y-4">
            <p class="text-sm text-slate-700">Password sementara:</p>
            <p id="reset-password-teks"
                class="text-center text-2xl font-mono font-bold tracking-widest text-[#1F3864] bg-slate-50 border border-slate-200 rounded-xl py-3 select-all">
            </p>
            <p class="text-xs text-slate-500 leading-relaxed">
                Sampaikan langsung ke pelanggan, jangan lewat grup. Minta pelanggan masuk lalu mengganti password lewat
                Profil. Password ini tidak bisa ditampilkan lagi setelah jendela ditutup.
            </p>
            <div class="flex justify-end">
                <button type="button"
                    class="btn-tutup-reset-password px-4 py-2.5 rounded-xl bg-[#1F3864] text-white text-sm font-bold hover:bg-[#152747] cursor-pointer">
                    Tutup
                </button>
            </div>
        </div>
    </div>
</div>
