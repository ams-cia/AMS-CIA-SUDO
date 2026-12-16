{{-- Navigasi halaman tabel (10 baris per halaman) untuk tabel yang dipaginasi di browser.
     Dipakai di dalam komponen Alpine yang memiliki properti `pager` (window.amsPager, resources/js/table-pager.js).
     items: ekspresi Alpine berisi seluruh baris hasil filter, mis. "filtered" atau "matches".
     Tampilan sama dengan paginasi server: resources/views/vendor/pagination/ams.blade.php --}}
@props(['items' => 'filtered', 'label' => 'data'])

@php $total = "({$items}).length"; @endphp

<div x-show="{{ $total }} > 0" x-cloak x-init="$watch('window.amsPagerKeys({{ $items }})', () => pager.page = 1)"
    {{ $attributes->merge(['class' => 'flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-t border-gray-100 bg-white text-xs text-gray-500']) }}>
    <p>
        Menampilkan <span class="font-semibold text-gray-700 tabular-nums" x-text="pager.from({{ $total }}) + '–' + pager.to({{ $total }})"></span>
        dari <span class="font-semibold text-gray-700 tabular-nums" x-text="{{ $total }}"></span> {{ $label }}
    </p>

    <nav x-show="pager.pageCount({{ $total }}) > 1" class="flex items-center gap-1" aria-label="Navigasi halaman">
        <button type="button" @click="pager.go(pager.current({{ $total }}) - 1, {{ $total }})" :disabled="pager.current({{ $total }}) === 1"
            class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-600 hover:border-citilinkGreen hover:text-citilinkDarkGreen disabled:opacity-40 disabled:pointer-events-none transition"
            aria-label="Halaman sebelumnya" title="Halaman sebelumnya">
            <i class="fa-solid fa-chevron-left text-[10px]"></i>
        </button>

        <template x-for="(item, index) in pager.pages({{ $total }})" :key="index">
            <span>
                <span x-show="item === '…'" class="h-8 w-6 inline-flex items-center justify-center text-gray-400">…</span>
                <button type="button" x-show="item !== '…'" @click="pager.go(item, {{ $total }})"
                    class="h-8 min-w-[2rem] px-2 inline-flex items-center justify-center rounded-lg border font-semibold tabular-nums transition"
                    :class="item === pager.current({{ $total }}) ? 'bg-citilinkDarkGreen border-citilinkDarkGreen text-white' : 'bg-white border-gray-200 text-gray-700 hover:border-citilinkGreen hover:text-citilinkDarkGreen'"
                    :aria-current="item === pager.current({{ $total }}) ? 'page' : null"
                    :aria-label="'Halaman ' + item" x-text="item"></button>
            </span>
        </template>

        <button type="button" @click="pager.go(pager.current({{ $total }}) + 1, {{ $total }})" :disabled="pager.current({{ $total }}) === pager.pageCount({{ $total }})"
            class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-600 hover:border-citilinkGreen hover:text-citilinkDarkGreen disabled:opacity-40 disabled:pointer-events-none transition"
            aria-label="Halaman berikutnya" title="Halaman berikutnya">
            <i class="fa-solid fa-chevron-right text-[10px]"></i>
        </button>
    </nav>
</div>
