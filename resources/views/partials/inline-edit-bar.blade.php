{{--
    Bar aksi mode "Edit di Review" (resources/js/inline-review-edit.js) — dipakai Pratinjau LHP (Penyelia) & review KKP (Ketua Tim).
    Parameter: $url (PATCH simpan), $doc (selector dokumen), $paginatedClass, $title, $hint.
    Tombol masuk dirender terpisah oleh halaman: <button data-inline-start>.
--}}
<div data-inline-edit data-url="{{ $url }}" data-csrf="{{ csrf_token() }}" data-doc="{{ $doc }}" data-paginated-class="{{ $paginatedClass }}">
    <div data-inline-bar class="hidden fixed bottom-4 inset-x-4 lg:left-72 z-40 mx-auto max-w-4xl rounded-2xl bg-white/95 backdrop-blur border border-amber-200 shadow-2xl px-4 py-3 flex flex-wrap items-center gap-3">
        <div class="min-w-0 flex-1">
            <p class="text-xs font-black text-amber-800"><i class="fa-solid fa-i-cursor mr-1"></i> {{ $title ?? 'Edit di Review' }}</p>
            <p class="text-[11px] text-gray-500" data-inline-status>Mode edit aktif — klik isi yang bergaris biru lalu ketik.</p>
            <p class="text-[10px] text-gray-400">{{ $hint }}</p>
        </div>
        <button type="button" data-inline-refresh class="px-3 py-2 rounded-xl border border-gray-200 bg-white hover:bg-gray-50 text-gray-700 text-xs font-bold transition">
            <i class="fa-solid fa-file-lines mr-1"></i> Perbarui halaman
        </button>
        <button type="button" data-inline-cancel class="px-3 py-2 rounded-xl border border-gray-200 bg-white hover:bg-gray-50 text-gray-700 text-xs font-bold transition">Batal</button>
        <button type="button" data-inline-save class="px-4 py-2 rounded-xl bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-black shadow-sm transition">
            <i class="fa-solid fa-floppy-disk mr-1"></i> Simpan
        </button>
    </div>
</div>
