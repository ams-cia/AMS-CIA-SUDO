{{--
    Multi-select dropdown (checkbox) — hasil pilihan tampil sebagai "Finance, IT, Human Capital".

    $name        : nama input array (mis. division_ids)
    $id          : id tombol (untuk label)
    $options     : [['id' => '1', 'name' => 'Finance', 'code' => 'JKT...'], ...]
    $selected    : id terpilih (string)
    $placeholder : teks saat belum ada pilihan
--}}
@php $inputClass = 'w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen'; @endphp
<div x-data="multiSelect(@js($options), @js($selected))" class="relative" @click.outside="open = false" @keydown.escape="open = false">
    <template x-for="value in selected" :key="value">
        <input type="hidden" name="{{ $name }}[]" :value="value">
    </template>

    <button id="{{ $id }}" type="button" @click="open = !open" class="{{ $inputClass }} border bg-white px-3 py-2 text-left flex items-center justify-between gap-2">
        <span class="truncate" :class="selected.length ? 'text-gray-900' : 'text-gray-500'" x-text="label || @js($placeholder)"></span>
        <span class="flex items-center gap-2 shrink-0">
            <span x-show="selected.length" x-cloak class="px-1.5 py-0.5 rounded bg-emerald-100 text-citilinkDarkGreen text-[10px] font-bold" x-text="selected.length"></span>
            <i class="fa-solid fa-chevron-down text-[10px] text-gray-400 transition" :class="open && 'rotate-180'"></i>
        </span>
    </button>

    <div x-show="open" x-cloak x-transition.opacity class="absolute z-30 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg">
        <div class="p-2 border-b border-gray-100">
            <input type="search" x-model="query" placeholder="Cari..." class="w-full border-gray-200 rounded-md text-xs focus:border-citilinkGreen focus:ring-citilinkGreen">
        </div>
        <div class="max-h-60 overflow-y-auto py-1">
            <template x-for="option in filtered" :key="option.id">
                <label class="flex items-center gap-2 px-3 py-1.5 text-sm hover:bg-emerald-50/60 cursor-pointer">
                    <input type="checkbox" :value="option.id" x-model="selected" class="rounded border-gray-300 text-citilinkDarkGreen focus:ring-citilinkGreen">
                    <span class="flex-1 text-gray-800" x-text="option.name"></span>
                    <span class="font-mono text-[10px] text-gray-400" x-text="option.code"></span>
                </label>
            </template>
            <p x-show="!filtered.length" class="px-3 py-2 text-xs text-gray-400">Tidak ada hasil.</p>
        </div>
        <div class="flex items-center justify-between px-3 py-2 border-t border-gray-100 text-[11px]">
            <span class="text-gray-500"><span x-text="selected.length"></span> dipilih</span>
            <span class="flex gap-3 font-bold">
                <button type="button" x-show="selected.length" @click="selected = []" class="text-gray-500 hover:text-red-600">Bersihkan</button>
                <button type="button" @click="open = false" class="text-citilinkDarkGreen hover:underline">Selesai</button>
            </span>
        </div>
    </div>
</div>

@once
    <script>
        window.multiSelect = function (options, selected) {
            return {
                options,
                selected,
                open: false,
                query: '',

                get filtered() {
                    const q = this.query.trim().toLowerCase();
                    return q ? this.options.filter(o => (o.name + ' ' + (o.code || '')).toLowerCase().includes(q)) : this.options;
                },

                // Urut sesuai daftar opsi
                get label() {
                    return this.options.filter(o => this.selected.includes(o.id)).map(o => o.name).join(', ');
                },
            };
        };
    </script>
@endonce
