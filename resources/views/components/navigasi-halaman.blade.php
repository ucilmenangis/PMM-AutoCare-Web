{{-- Navigasi halaman untuk daftar yang datanya bisa banyak. `satuan` contoh: "pesanan", "sparepart". --}}
@props(['paginator', 'satuan', 'label'])

@if ($paginator->hasPages())
    <nav class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-6 py-4 border-t border-slate-100"
        aria-label="{{ $label }}">
        <p class="text-xs text-slate-500">
            Menampilkan <strong>{{ $paginator->firstItem() }}</strong>–<strong>{{ $paginator->lastItem() }}</strong>
            dari <strong>{{ $paginator->total() }}</strong> {{ $satuan }}
        </p>

        <div class="flex items-center gap-2 flex-wrap">
            @if ($paginator->onFirstPage())
                <span
                    class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-xl bg-slate-100 text-slate-400 cursor-not-allowed"
                    aria-disabled="true">Sebelumnya</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev"
                    class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-xl bg-white text-[#1F3864] border border-slate-200 hover:bg-[#1F3864] hover:text-white transition-all">
                    Sebelumnya
                </a>
            @endif

            @foreach ($paginator->getUrlRange(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2)) as $halaman => $url)
                @if ($halaman === $paginator->currentPage())
                    <span aria-current="page"
                        class="inline-flex items-center justify-center min-w-9 px-2.5 py-2 text-xs font-bold rounded-xl bg-[#1F3864] text-white shadow-sm">
                        {{ $halaman }}
                    </span>
                @else
                    <a href="{{ $url }}"
                        class="inline-flex items-center justify-center min-w-9 px-2.5 py-2 text-xs font-semibold rounded-xl bg-white text-slate-600 border border-slate-200 hover:bg-slate-100 transition-colors">
                        {{ $halaman }}
                    </a>
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next"
                    class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-xl bg-white text-[#1F3864] border border-slate-200 hover:bg-[#1F3864] hover:text-white transition-all">
                    Berikutnya
                </a>
            @else
                <span
                    class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-xl bg-slate-100 text-slate-400 cursor-not-allowed"
                    aria-disabled="true">Berikutnya</span>
            @endif
        </div>
    </nav>
@endif
