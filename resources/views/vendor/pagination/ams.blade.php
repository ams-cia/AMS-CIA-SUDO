{{-- Paginasi server (tampilan bawaan seluruh ->links(), lihat AppServiceProvider).
     Tampilannya sama dengan paginasi tabel di browser: resources/views/components/table-pager.blade.php
     Label jumlah data dapat diganti: $paginator->links(null, ['label' => 'risiko']) --}}
@php
    $label ??= 'data';
    $current = $paginator->currentPage();
    $last = $paginator->lastPage();

    // Nomor halaman yang ditampilkan, mis. [1, '…', 4, 5, 6, '…', 12] (sama dengan amsPager.pages)
    if ($last <= 7) {
        $pages = range(1, $last);
    } else {
        $start = max(2, min($current - 1, $last - 4));
        $end = min($last - 1, max($current + 1, 5));
        $pages = [1, ...($start > 2 ? ['…'] : []), ...range($start, $end), ...($end < $last - 1 ? ['…'] : []), $last];
    }

    $arrow = 'h-8 w-8 inline-flex items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-600 transition';
@endphp

@if ($paginator->total() > 0)
    <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-t border-gray-100 bg-white text-xs text-gray-500">
        <p>
            Menampilkan <span class="font-semibold text-gray-700 tabular-nums">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</span>
            dari <span class="font-semibold text-gray-700 tabular-nums">{{ $paginator->total() }}</span> {{ $label }}
        </p>

        @if ($paginator->hasPages())
            <nav class="flex items-center gap-1" aria-label="Navigasi halaman">
                @if ($paginator->onFirstPage())
                    <span class="{{ $arrow }} opacity-40" aria-disabled="true" aria-label="Halaman sebelumnya"><i class="fa-solid fa-chevron-left text-[10px]"></i></span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $arrow }} hover:border-citilinkGreen hover:text-citilinkDarkGreen" aria-label="Halaman sebelumnya" title="Halaman sebelumnya">
                        <i class="fa-solid fa-chevron-left text-[10px]"></i>
                    </a>
                @endif

                @foreach ($pages as $page)
                    @if ($page === '…')
                        <span class="h-8 w-6 inline-flex items-center justify-center text-gray-400">…</span>
                    @elseif ($page === $current)
                        <span class="h-8 min-w-[2rem] px-2 inline-flex items-center justify-center rounded-lg border font-semibold tabular-nums bg-citilinkDarkGreen border-citilinkDarkGreen text-white" aria-current="page">{{ $page }}</span>
                    @else
                        <a href="{{ $paginator->url($page) }}" class="h-8 min-w-[2rem] px-2 inline-flex items-center justify-center rounded-lg border font-semibold tabular-nums transition bg-white border-gray-200 text-gray-700 hover:border-citilinkGreen hover:text-citilinkDarkGreen" aria-label="Halaman {{ $page }}">{{ $page }}</a>
                    @endif
                @endforeach

                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $arrow }} hover:border-citilinkGreen hover:text-citilinkDarkGreen" aria-label="Halaman berikutnya" title="Halaman berikutnya">
                        <i class="fa-solid fa-chevron-right text-[10px]"></i>
                    </a>
                @else
                    <span class="{{ $arrow }} opacity-40" aria-disabled="true" aria-label="Halaman berikutnya"><i class="fa-solid fa-chevron-right text-[10px]"></i></span>
                @endif
            </nav>
        @endif
    </div>
@endif
