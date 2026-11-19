{{-- Pelanggan berhenti setelah servis ulang: pesanan ditutup Selesai dengan Catatan. --}}
<div id="modal-berhenti"
    class="fixed inset-0 m-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm transition-all duration-200 hidden opacity-0"
    aria-labelledby="modal-berhenti-title" role="dialog" aria-modal="true">
    <div class="bg-white w-full max-w-lg rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all duration-200 scale-95"
        id="modal-berhenti-card">

        <div class="bg-rose-700 text-white px-6 py-4 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center font-bold shadow-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div>
                    <h3 id="modal-berhenti-title" class="font-bold text-base text-white tracking-tight">
                        Berhenti dan Ambil Mobil
                    </h3>
                    <p class="text-xs text-rose-100 font-normal">Pesanan {{ $pesanan->kode_pesanan }}</p>
                </div>
            </div>
            <button type="button"
                class="btn-close-berhenti text-rose-100 hover:text-white hover:bg-white/10 p-1.5 rounded-lg transition-colors focus:outline-none"
                aria-label="Tutup popup">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <form id="form-berhenti" action="{{ route('admin.pesanan.berhenti', $pesanan) }}" method="post"
            data-method="patch" class="p-6 space-y-4">
            @csrf

            <p class="text-xs text-slate-600 leading-relaxed">
                Pesanan ditutup sebagai Selesai dengan Catatan. Mobil dapat diambil pelanggan
                dan servis ulang dihentikan.
            </p>

            <div>
                <label for="berhenti-alasan" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">
                    Alasan Berhenti <span class="text-rose-500">*</span>
                </label>
                <textarea id="berhenti-alasan" name="alasan" rows="3" required minlength="10" maxlength="255"
                    placeholder="Contoh: Pelanggan memilih mengambil mobil karena keluhan sudah tidak mengganggu."
                    class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-rose-600 focus:bg-white shadow-sm resize-none"></textarea>
                <p class="text-[11px] text-slate-500 mt-1">Minimal 10 karakter; alasan dicatat di riwayat pesanan.</p>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <button type="button"
                    class="btn-cancel-berhenti px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs sm:text-sm font-semibold hover:bg-slate-100 transition-colors">
                    Batal
                </button>
                <button type="submit"
                    class="px-5 py-2.5 rounded-xl bg-rose-700 hover:bg-rose-800 text-white font-bold text-xs sm:text-sm transition-all shadow-md hover:shadow-lg cursor-pointer">
                    Ya, Berhenti dan Ambil Mobil
                </button>
            </div>
        </form>

    </div>
</div>
