{{-- Satu modal untuk tambah dan ubah pemasok; judul, URL, dan isian diatur app.js. --}}
<div id="modal-pemasok"
    class="fixed inset-0 m-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm transition-all duration-200 hidden opacity-0"
    aria-labelledby="modal-pemasok-judul" role="dialog" aria-modal="true">
    <div id="modal-pemasok-card"
        class="bg-white w-full max-w-lg rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all duration-200 scale-95">

        <div class="bg-[#1F3864] text-white px-6 py-4 flex items-center justify-between">
            <div>
                <h3 id="modal-pemasok-judul" class="font-bold text-base text-white tracking-tight">Tambah Pemasok</h3>
                <p class="text-xs text-slate-300">Pemasok nonaktif tidak muncul di form pembelian.</p>
            </div>
            <button type="button" class="btn-close-pemasok text-slate-300 hover:text-white p-1.5 rounded-lg transition-colors"
                aria-label="Tutup modal">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <form id="form-pemasok" action="{{ route('admin.pemasok.store') }}" method="post"
            data-url-tambah="{{ route('admin.pemasok.store') }}" class="p-6 space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label for="pemasok-nama" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                        Nama Pemasok <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" id="pemasok-nama" name="nama" required minlength="3" maxlength="100"
                        placeholder="Contoh: Toko Oli Jaya"
                        class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white font-semibold shadow-sm">
                </div>

                <div>
                    <label for="pemasok-no-hp" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                        No HP
                    </label>
                    <input type="text" id="pemasok-no-hp" name="no_hp" inputmode="numeric" maxlength="13"
                        placeholder="08xxxxxxxxxx"
                        class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white font-semibold shadow-sm">
                </div>

                <div>
                    <label for="pemasok-komisi" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                        Komisi dari Pemasok (%)
                    </label>
                    <input type="number" id="pemasok-komisi" name="komisi_persen" min="0" max="100" step="0.01"
                        value="0"
                        class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white font-semibold shadow-sm">
                    <p class="text-[11px] text-slate-500 mt-1">Persen dari total pembelian bulan berjalan.</p>
                </div>

                <div class="sm:col-span-2">
                    <label for="pemasok-alamat" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                        Alamat
                    </label>
                    <input type="text" id="pemasok-alamat" name="alamat" maxlength="255"
                        placeholder="Jalan, kota"
                        class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white font-semibold shadow-sm">
                </div>

                <div class="sm:col-span-2">
                    <label for="pemasok-catatan" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                        Catatan
                    </label>
                    <input type="text" id="pemasok-catatan" name="catatan" maxlength="255"
                        placeholder="Opsional, misalnya syarat pembayaran"
                        class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white font-semibold shadow-sm">
                </div>
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="hidden" name="aktif" value="0">
                <input type="checkbox" id="pemasok-aktif" name="aktif" value="1" checked
                    class="rounded border-slate-300 text-[#1F3864] focus:ring-[#1F3864]">
                Aktif (bisa dipilih saat mencatat pembelian)
            </label>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100">
                <button type="button"
                    class="btn-close-pemasok px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs sm:text-sm font-semibold hover:bg-slate-100 transition-colors">
                    Batal
                </button>
                <button type="submit"
                    class="px-5 py-2.5 rounded-xl bg-[#1F3864] hover:bg-[#152747] text-white font-bold text-xs sm:text-sm transition-all shadow-md hover:shadow-lg cursor-pointer">
                    Simpan
                </button>
            </div>
        </form>
    </div>
</div>
