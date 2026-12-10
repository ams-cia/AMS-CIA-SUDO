{{--
    Upload lampiran multi-file per bagian temuan (Kondisi / Kriteria / Sebab / Komentar Pejabat).
    File baru dikumpulkan di browser (bisa ditambah bertahap lewat "+ Tambah Upload" dan dihapus sebelum disimpan),
    lalu dikirim sebagai attachments[{section}][]. Lampiran tersimpan dapat ditandai hapus (remove_attachments[]).

    $section  : kunci Finding::ATTACHMENT_SECTIONS
    $existing : lampiran tersimpan untuk bagian ini (Collection<AuditDocument>)
    $prefix   : (opsional) awalan nama input bila satu form memuat banyak temuan, mis. findings[12]
                → findings[12][attachments][kondisi][] dan findings[12][remove_attachments][]
--}}
@use('App\Models\AuditDocument')
@php
    $existing = $existing ?? collect();
    $prefix = $prefix ?? '';
    $inputName = $prefix ? "{$prefix}[attachments][{$section}][]" : "attachments[{$section}][]";
    $removeName = $prefix ? "{$prefix}[remove_attachments][]" : 'remove_attachments[]';
    // findings[12] → findings.12.remove_attachments (old input setelah validasi gagal)
    $oldRemove = $prefix ? str_replace(['[', ']'], ['.', ''], $prefix).'.remove_attachments' : 'remove_attachments';
    $pickerId = 'attachments-'.($prefix ? preg_replace('/\D/', '', $prefix).'-' : '').$section;
    $label = \App\Models\Finding::ATTACHMENT_SECTIONS[$section]['label'];
    $saved = $existing->map(fn ($d) => [
        'id' => (string) $d->id,
        'name' => $d->file_name,
        'size' => $d->size_label,
        'url' => route('documents.download', $d),
    ])->values();
@endphp
<div x-data="attachmentField(@js($saved), @js(array_map('strval', (array) old($oldRemove, []))))" class="mt-2">
    <input x-ref="input" type="file" name="{{ $inputName }}" multiple class="hidden">
    <input x-ref="picker" id="{{ $pickerId }}" type="file" multiple class="sr-only"
        accept="{{ collect(AuditDocument::FILE_TYPES)->map(fn ($t) => '.'.$t)->implode(',') }}"
        @change="add($event.target.files); $event.target.value = ''">

    <div class="flex flex-wrap items-center gap-2">
        <button type="button" x-show="!total" @click="$refs.picker.click()"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-dashed border-gray-300 hover:border-citilinkGreen hover:bg-emerald-50/50 text-xs font-semibold text-gray-700 transition">
            <i class="fa-solid fa-cloud-arrow-up text-citilinkDarkGreen"></i> Upload File {{ $label }}
        </button>
        <button type="button" x-show="total" x-cloak @click="$refs.picker.click()" :disabled="files.length >= max"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-citilinkGreen bg-emerald-50 hover:bg-emerald-100 text-xs font-bold text-citilinkDarkGreen transition disabled:opacity-50 disabled:cursor-not-allowed">
            <i class="fa-solid fa-plus"></i> Tambah Upload
        </button>
        <span class="text-[10px] text-gray-400">{{ strtoupper(implode(', ', AuditDocument::FILE_TYPES)) }} · maks. 20 MB/file · maks. 10 file baru</span>
    </div>

    <p x-show="error" x-cloak x-text="error" class="mt-1 text-[11px] text-red-600"></p>

    <ul x-show="total" x-cloak class="mt-2 divide-y divide-gray-100 border border-gray-100 rounded-lg">
        <template x-for="doc in saved" :key="'s' + doc.id">
            <li class="flex items-center gap-2 px-3 py-1.5 text-xs" :class="removed.includes(doc.id) ? 'bg-red-50/60' : ''">
                <i class="fa-regular fa-file text-gray-400"></i>
                <a :href="doc.url" class="min-w-0 flex-1 truncate font-medium hover:underline" :class="removed.includes(doc.id) ? 'line-through text-gray-400' : 'text-gray-800'" x-text="doc.name"></a>
                <span class="text-[10px] text-gray-400 whitespace-nowrap" x-text="removed.includes(doc.id) ? 'dihapus saat disimpan' : doc.size + ' · tersimpan'"></span>
                <template x-if="removed.includes(doc.id)">
                    <input type="hidden" name="{{ $removeName }}" :value="doc.id">
                </template>
                <button type="button" @click="toggle(doc.id)" class="px-1.5 text-gray-400 hover:text-red-600"
                    :title="removed.includes(doc.id) ? 'Batalkan hapus' : 'Hapus file'">
                    <i class="fa-solid" :class="removed.includes(doc.id) ? 'fa-rotate-left' : 'fa-xmark'"></i>
                </button>
            </li>
        </template>
        <template x-for="(file, index) in files" :key="'n' + index + file.name">
            <li class="flex items-center gap-2 px-3 py-1.5 text-xs bg-emerald-50/40">
                <i class="fa-regular fa-file text-citilinkDarkGreen"></i>
                <span class="min-w-0 flex-1 truncate font-medium text-gray-800" x-text="file.name"></span>
                <span class="text-[10px] text-gray-400 whitespace-nowrap" x-text="size(file) + ' · baru'"></span>
                <button type="button" @click="remove(index)" class="px-1.5 text-gray-400 hover:text-red-600" title="Hapus file">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </li>
        </template>
    </ul>
</div>

@once
    <script>
        window.attachmentField = function (saved, removed) {
            return {
                saved,
                removed,
                files: [],
                error: '',
                max: 10,
                maxBytes: 20 * 1024 * 1024,

                get total() {
                    return this.saved.length + this.files.length;
                },

                add(list) {
                    this.error = '';
                    for (const file of Array.from(list || [])) {
                        if (this.files.some(f => f.name === file.name && f.size === file.size && f.lastModified === file.lastModified)) continue;
                        if (file.size > this.maxBytes) { this.error = file.name + ' melebihi 20 MB.'; continue; }
                        if (this.files.length >= this.max) { this.error = 'Maksimal ' + this.max + ' file baru per bagian.'; break; }
                        this.files.push(file);
                    }
                    this.sync();
                },

                remove(index) {
                    this.files.splice(index, 1);
                    this.error = '';
                    this.sync();
                },

                toggle(id) {
                    this.removed = this.removed.includes(id) ? this.removed.filter(r => r !== id) : [...this.removed, id];
                },

                // Isi input yang dikirim dengan daftar file terkini
                sync() {
                    const transfer = new DataTransfer();
                    this.files.forEach(f => transfer.items.add(f));
                    this.$refs.input.files = transfer.files;
                },

                size(file) {
                    return file.size >= 1048576 ? (file.size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(file.size / 1024)) + ' KB';
                },
            };
        };
    </script>
@endonce
