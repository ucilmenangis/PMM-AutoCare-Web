{{--
    Daftar centang keahlian dari kosakata yang sudah ada, ditambah satu
    kolom "Keahlian lain". Batas 4 centang diatur di resources/js/app.js.
--}}
@php
    $idDepan = $idDepan ?? 'tambah';
@endphp

<fieldset class="space-y-2" data-pilih-keahlian>
    <legend class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
        Keahlian <span class="text-rose-500">*</span>
    </legend>

    @if (($kosakataKeahlian ?? collect())->isEmpty())
        <p class="text-[11px] text-slate-500">
            Belum ada keahlian lain di bengkel ini. Isi kolom "Keahlian lain" untuk keahlian pertama.
        </p>
    @else
        <div class="grid grid-cols-2 gap-2">
            @foreach ($kosakataKeahlian as $keahlian)
                <label
                    class="flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer hover:border-[#1F3864]/40 transition-colors">
                    <input type="checkbox" name="keahlian[]" value="{{ $keahlian }}"
                        class="cek-keahlian w-4 h-4 rounded border-slate-300 text-[#1F3864] focus:ring-[#1F3864] cursor-pointer">
                    <span class="text-xs font-semibold text-slate-700">{{ ucfirst($keahlian) }}</span>
                </label>
            @endforeach
        </div>
    @endif

    <div>
        <label for="{{ $idDepan }}-keahlian-lain" class="block text-[11px] font-semibold text-slate-500 mt-1">
            Keahlian lain
        </label>
        <input type="text" id="{{ $idDepan }}-keahlian-lain" data-input-keahlian-lain maxlength="100"
            placeholder="Contoh: body &amp; cat. Pisahkan dengan koma bila lebih dari satu."
            class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white shadow-sm">
    </div>

    <p class="text-[11px] text-slate-400" data-batas-keahlian>
        Maksimal 4 keahlian. Keahlian yang sudah ada di daftar tidak perlu ditulis ulang.
    </p>
</fieldset>
