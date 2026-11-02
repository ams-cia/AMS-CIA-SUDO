{{--
    Riwayat perubahan master data di side panel (Alpine). Membaca `current.history` dari komponen induk:
    [{action, user, at, changes: [{field, before, after}], note, meta}] (HasChangeHistory::historyEntries()).
    Versi Blade (halaman Edit) ada di departments/partials/history.
--}}
<div>
    <h4 class="text-[10px] font-bold uppercase tracking-widest text-gray-500 mb-2">
        Riwayat Perubahan <span class="text-gray-400" x-text="'(' + current.history.length + ')'"></span>
    </h4>
    <p x-show="current.history.length === 0" class="text-xs text-gray-400">Belum ada riwayat perubahan.</p>
    <template x-for="(entry, index) in current.history" :key="index">
        <div class="relative pl-6 pb-4 border-l-2" :class="index === current.history.length - 1 ? 'border-transparent pb-0' : 'border-gray-200'">
            <span class="absolute -left-[7px] top-0.5 w-3 h-3 rounded-full ring-4 ring-white"
                :class="{ 'Dibuat': 'bg-citilinkGreen', 'Diubah': 'bg-amber-500', 'Dihapus': 'bg-red-500' }[entry.action] || 'bg-violet-500'"></span>
            <p class="text-xs text-gray-800"><span class="font-bold" x-text="entry.action"></span> oleh <span class="font-bold" x-text="entry.user"></span></p>
            <p class="text-[11px] text-gray-500" x-text="entry.at"></p>
            <p x-show="entry.meta" class="text-[11px] font-semibold text-violet-700" x-text="entry.meta"></p>
            <ul class="mt-2 space-y-1" x-show="entry.changes.length">
                <template x-for="change in entry.changes" :key="change.field">
                    <li class="text-[11px] text-gray-700">
                        <span class="font-semibold" x-text="change.field + ':'"></span>
                        <span class="line-through text-red-600/80" x-text="change.before !== null && String(change.before).trim() !== '' ? change.before : '(kosong)'"></span>
                        <i class="fa-solid fa-arrow-right text-[9px] text-gray-400 mx-0.5"></i>
                        <span class="font-semibold text-emerald-700" x-text="change.after !== null && String(change.after).trim() !== '' ? change.after : '(kosong)'"></span>
                    </li>
                </template>
            </ul>
            <p x-show="entry.note" class="mt-2 text-[11px] text-gray-700 bg-gray-50 border border-gray-100 rounded-md px-2.5 py-1.5 whitespace-pre-line">
                <span class="font-semibold">Catatan:</span> <span x-text="entry.note"></span>
            </p>
        </div>
    </template>
</div>
