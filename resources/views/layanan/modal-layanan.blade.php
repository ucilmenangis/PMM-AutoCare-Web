{{-- Satu modal untuk tambah dan ubah; judul, URL, dan isian diatur JS dari tombol yang dibuka. --}}
<div id="modal-layanan"
    class="fixed inset-0 m-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm transition-all duration-200 hidden opacity-0"
    aria-labelledby="modal-layanan-judul" role="dialog" aria-modal="true">
    <div id="modal-layanan-card"
        class="bg-white w-full max-w-lg rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all duration-200 scale-95">

        <div class="bg-[#1F3864] text-white px-6 py-4 flex items-center justify-between">
            <div>
                <h3 id="modal-layanan-judul" class="font-bold text-base text-white tracking-tight">Tambah Layanan</h3>
                <p class="text-xs text-slate-300">Harga baru hanya berlaku untuk pesanan berikutnya</p>
            </div>
            <button type="button" class="btn-close-layanan text-slate-300 hover:text-white p-1.5 rounded-lg transition-colors"
                aria-label="Tutup modal">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <form id="form-layanan" action="{{ route('admin.layanan.store') }}" method="post"
            data-url-tambah="{{ route('admin.layanan.store') }}" class="p-6 space-y-4">
            @csrf

            <div>
                <label for="layanan-nama" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                    Nama Layanan <span class="text-rose-500">*</span>
                </label>
                <input type="text" id="layanan-nama" name="nama_layanan" required minlength="3" maxlength="100"
                    placeholder="Contoh: Servis Rem"
                    class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white font-semibold shadow-sm">
            </div>

            <div>
                <label for="layanan-kategori" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                    Kategori <span class="text-rose-500">*</span>
                </label>
                {{-- Daftar kecil dan tetap (keahlian mekanik), jadi select biasa cukup. --}}
                <select id="layanan-kategori" name="kategori" required
                    class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white font-semibold shadow-sm">
                    <option value="">Pilih kategori</option>
                    @foreach ($pilihanKategori as $kategori)
                        <option value="{{ $kategori }}">{{ ucfirst($kategori) }}</option>
                    @endforeach
                </select>
                <p class="text-[11px] text-slate-500 mt-1">Dipakai untuk menandai mekanik yang keahliannya cocok.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="layanan-harga" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                        Harga Jasa (Rp) <span class="text-rose-500">*</span>
                    </label>
                    <input type="number" id="layanan-harga" name="harga_jasa" required step="1"
                        min="{{ \App\Http\Controllers\Admin\LayananController::HARGA_MIN }}"
                        max="{{ \App\Http\Controllers\Admin\LayananController::HARGA_MAKS }}"
                        class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white font-semibold shadow-sm">
                </div>
                <div>
                    <label for="layanan-estimasi" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                        Estimasi (menit) <span class="text-rose-500">*</span>
                    </label>
                    <input type="number" id="layanan-estimasi" name="estimasi_menit" required step="1"
                        min="{{ \App\Http\Controllers\Admin\LayananController::ESTIMASI_MIN }}"
                        max="{{ \App\Services\DeadlineService::DURASI_MAKS }}"
                        class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white font-semibold shadow-sm">
                </div>
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="hidden" name="aktif" value="0">
                <input type="checkbox" id="layanan-aktif" name="aktif" value="1" checked
                    class="rounded border-slate-300 text-[#1F3864] focus:ring-[#1F3864]">
                Aktif (bisa dipesan pelanggan)
            </label>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100">
                <button type="button"
                    class="btn-close-layanan px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs sm:text-sm font-semibold hover:bg-slate-100 transition-colors">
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
