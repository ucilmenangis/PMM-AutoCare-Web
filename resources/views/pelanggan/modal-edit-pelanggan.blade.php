<!-- ================== MODAL UBAH PELANGGAN ================== -->
<div id="modal-edit-pelanggan"
    class="fixed inset-0 m-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm transition-all duration-200 hidden opacity-0"
    aria-labelledby="modal-edit-pelanggan-title" role="dialog" aria-modal="true">
    <div class="bg-white w-full max-w-lg rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all duration-200 scale-95"
        id="modal-edit-pelanggan-card">

        <div class="bg-[#1F3864] text-white px-6 py-4 flex items-center justify-between">
            <div>
                <h3 id="modal-edit-pelanggan-title" class="font-bold text-base text-white tracking-tight">
                    Ubah Data Pelanggan
                </h3>
                <p class="text-xs text-slate-300">Perbarui informasi akun pelanggan</p>
            </div>
            <button type="button"
                class="btn-close-edit-pelanggan text-slate-300 hover:text-white p-1.5 rounded-lg transition-colors focus:outline-none"
                aria-label="Tutup modal">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        {{-- action diisi dari JS (data-url pada tombol Ubah), karena tiap pelanggan punya URL berbeda. --}}
        <form id="form-edit-pelanggan" action="#" method="post" data-method="put" class="p-6 space-y-4">
            @csrf

            <div>
                <label for="edit-nama-pelanggan" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                    Nama <span class="text-rose-500">*</span>
                </label>
                <input type="text" id="edit-nama-pelanggan" name="nama" required maxlength="100"
                    class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white font-semibold shadow-sm">
            </div>

            <div>
                <label for="edit-email-pelanggan" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                    Email <span class="text-rose-500">*</span>
                </label>
                <input type="email" id="edit-email-pelanggan" name="email" required maxlength="150"
                    class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white shadow-sm">
                <p class="text-[11px] text-slate-400 mt-1">Dipakai pelanggan untuk masuk ke aplikasi.</p>
            </div>

            <div>
                <label for="edit-no-hp-pelanggan" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                    Nomor HP <span class="text-rose-500">*</span>
                </label>
                <input type="text" id="edit-no-hp-pelanggan" name="no_hp" required
                    inputmode="numeric" pattern="[0-9]{10,13}" minlength="10" maxlength="13"
                    class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white shadow-sm">
                <p class="text-[11px] text-slate-400 mt-1">Angka saja, 10 sampai 13 digit.</p>
            </div>

            <div>
                <label for="edit-alamat-pelanggan" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                    Alamat
                </label>
                <textarea id="edit-alamat-pelanggan" name="alamat" rows="2" maxlength="500"
                    class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white shadow-sm"></textarea>
            </div>

            {{-- Untuk pelanggan yang lupa password: kosong berarti tidak diganti. --}}
            <div>
                <label for="edit-password-pelanggan" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                    Password Baru
                </label>
                <input type="text" id="edit-password-pelanggan" name="password" minlength="8" maxlength="72"
                    autocomplete="new-password" spellcheck="false"
                    class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white shadow-sm">
                <p class="text-[11px] text-slate-400 mt-1">
                    Isi hanya bila pelanggan lupa password, minimal 8 karakter. Kosongkan bila tidak diganti.
                    Pelanggan keluar dari aplikasi dan masuk lagi dengan password ini.
                </p>
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100">
                <button type="button"
                    class="btn-close-edit-pelanggan px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs sm:text-sm font-semibold hover:bg-slate-100 transition-colors">
                    Batal
                </button>
                <button type="submit"
                    class="px-5 py-2.5 rounded-xl bg-[#1F3864] hover:bg-[#152747] text-white font-bold text-xs sm:text-sm transition-all shadow-md hover:shadow-lg cursor-pointer">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>
