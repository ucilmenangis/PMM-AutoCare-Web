<!-- ================== MODAL PINDAH PEMILIK MOBIL ================== -->
<div id="modal-pindah-mobil"
    class="fixed inset-0 m-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm transition-all duration-200 hidden opacity-0"
    aria-labelledby="modal-pindah-mobil-title" role="dialog" aria-modal="true">
    <div id="modal-pindah-mobil-card"
        class="bg-white w-full max-w-lg max-h-[calc(100dvh-2rem)] flex flex-col rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all duration-200 scale-95">
        <div class="bg-[#1F3864] text-white px-6 py-4 flex items-center justify-between shrink-0">
            <div>
                <h3 id="modal-pindah-mobil-title" class="font-bold text-base tracking-tight">Pindah Pemilik Mobil</h3>
                <p class="text-xs text-slate-300" id="pindah-mobil-ringkas">Mobil bekas yang dijual ke pelanggan lain</p>
            </div>
            <button type="button" class="btn-tutup-pindah-mobil text-slate-300 hover:text-white p-1.5 rounded-lg"
                aria-label="Tutup modal">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <form id="form-pindah-mobil" class="p-6 space-y-4 overflow-y-auto" novalidate>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600 leading-relaxed">
                Pastikan STNK sudah atas nama pemilik baru. Hanya data mobil yang pindah; riwayat servis dan nota lama
                tetap milik pemilik lama dan tidak terlihat oleh pemilik baru.
            </div>

            <div>
                <span class="block text-xs font-semibold text-slate-600 mb-1.5">Pemilik baru <span class="text-rose-500">*</span></span>
                <input type="hidden" id="pindah-id-pelanggan" name="id_pelanggan_baru" value="">
                <div id="pilih-pemilik-baru" class="relative">
                    <button type="button" id="pilih-pemilik-baru-tombol" aria-haspopup="listbox" aria-expanded="false"
                        aria-controls="pilih-pemilik-baru-panel"
                        class="w-full text-sm bg-white border border-slate-300 rounded-xl p-3 flex items-center justify-between gap-2 text-left cursor-pointer focus:outline-none focus:ring-2 focus:ring-[#1F3864]">
                        <span id="pilih-pemilik-baru-label" class="truncate text-slate-400">Pilih pelanggan terdaftar</span>
                        <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>
                    <div id="pilih-pemilik-baru-panel"
                        class="hidden absolute z-30 mt-1 w-full bg-white border border-slate-200 rounded-xl shadow-lg overflow-hidden">
                        <div class="p-2 border-b border-slate-100">
                            <label for="pilih-pemilik-baru-cari" class="sr-only">Cari pelanggan</label>
                            <input type="search" id="pilih-pemilik-baru-cari" autocomplete="off" role="combobox"
                                aria-controls="pilih-pemilik-baru-daftar" aria-expanded="true"
                                placeholder="Cari nama atau no HP"
                                class="w-full text-sm bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white">
                        </div>
                        <ul id="pilih-pemilik-baru-daftar" role="listbox" aria-label="Daftar pelanggan"
                            class="max-h-56 overflow-y-auto py-1"></ul>
                    </div>
                </div>
                <p class="text-[11px] text-slate-400 mt-1">Pemilik baru harus sudah mendaftar lewat aplikasi.</p>
            </div>

            <div>
                <label for="pindah-alasan" class="block text-xs font-semibold text-slate-600 mb-1.5">
                    Alasan <span class="text-rose-500">*</span>
                </label>
                <textarea id="pindah-alasan" name="alasan" rows="2" required minlength="5" maxlength="255"
                    placeholder="Contoh: Dijual ke pemilik baru, STNK sudah dicek"
                    class="w-full text-sm bg-white border border-slate-300 rounded-xl p-3 focus:outline-none focus:ring-2 focus:ring-[#1F3864]"></textarea>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button"
                    class="btn-tutup-pindah-mobil px-4 py-2.5 rounded-xl border border-slate-300 text-sm font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                    class="px-4 py-2.5 rounded-xl bg-[#1F3864] text-white text-sm font-bold hover:bg-[#152747] cursor-pointer">
                    Pindahkan Mobil
                </button>
            </div>
        </form>
    </div>
</div>
