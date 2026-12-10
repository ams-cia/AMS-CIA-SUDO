{{-- Judul KKP tersimpan yang dihapus di form baru terhapus setelah Simpan: daftar + Batalkan (state Alpine workingPaperForm). --}}
<div x-show="removed.length" x-cloak data-kkp-pending-removal class="text-[11px] text-red-800 bg-red-50 border border-red-200 rounded-lg px-3 py-2 space-y-1.5">
    <p class="font-bold"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Belum tersimpan</p>
    <p>Judul KKP berikut baru terhapus setelah Anda menekan <strong>Simpan Perubahan</strong>:</p>
    <template x-for="(item, i) in removed" :key="item.section.key">
        <div class="flex items-start justify-between gap-2">
            <span class="min-w-0 break-words line-through" x-text="item.label"></span>
            <button type="button" @click="restoreSection(i)" class="shrink-0 font-bold text-citilinkDarkGreen hover:underline"><i class="fa-solid fa-rotate-left mr-0.5"></i> Batalkan</button>
        </div>
    </template>
</div>
