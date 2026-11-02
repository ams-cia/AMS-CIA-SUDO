{{-- Editor inline satu bagian draft SPT (hanya untuk Penyelia/pembuat selama REVIEW) --}}
@if ($review['canEdit'])
    <div x-show="editing === '{{ $field }}'" x-cloak class="print:hidden font-sans">
        <textarea x-model="editValue" rows="6" x-ref="editor_{{ $field }}"
            class="w-full text-sm leading-relaxed font-serif border border-blue-300 rounded-lg p-3 focus:ring-2 focus:ring-blue-200 focus:border-blue-400"></textarea>
        <p x-show="editError" x-text="editError" class="mt-1 text-xs text-red-600"></p>
        <div class="mt-2 flex items-center justify-between gap-2">
            <p class="text-[11px] text-gray-500"><i class="fa-solid fa-circle-info"></i> Highlight komentar akan menyesuaikan teks yang baru.</p>
            <div class="flex items-center gap-2">
                <button type="button" @click="cancelEdit()" class="px-3 py-1.5 text-xs font-bold text-gray-600 hover:bg-gray-100 rounded-lg transition">Batal</button>
                <button type="button" @click="saveEdit()" :disabled="saving"
                    class="px-3.5 py-1.5 text-xs font-bold bg-blue-600 hover:bg-blue-700 disabled:opacity-60 text-white rounded-lg shadow-sm transition inline-flex items-center gap-1.5">
                    <i class="fa-solid" :class="saving ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> Simpan perbaikan
                </button>
            </div>
        </div>
    </div>
@endif
