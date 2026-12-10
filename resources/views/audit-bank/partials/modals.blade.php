{{-- Modal Audit Bank: upload dokumen baru, ganti dokumen (versi baru), ubah informasi, riwayat versi.
     Berada di dalam komponen Alpine auditBankDetail (audit-bank/show.blade.php). --}}
@php
    $accept = collect($fileTypes)->map(fn ($t) => '.'.$t)->join(',');
    $typesLabel = strtoupper(implode(', ', $fileTypes));
    $input = 'w-full border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen';
    $label = 'block text-xs font-bold text-gray-700 mb-1';
@endphp

@if ($canManage)
    <!-- Upload dokumen baru -->
    <x-modal name="bank-upload" maxWidth="lg" focusable>
        <form method="POST" :action="storeUrl" enctype="multipart/form-data" class="p-6 space-y-4">
            @csrf
            <input type="hidden" name="category_id" :value="upload.categoryId">
            <div>
                <p class="text-[10px] font-bold tracking-wider text-citilinkDarkGreen uppercase">Upload Dokumen</p>
                <h3 class="text-lg font-black text-gray-900" x-text="upload.category"></h3>
            </div>
            <div>
                <label class="{{ $label }}" for="bank-upload-title">Nama dokumen <span class="text-red-500">*</span></label>
                <input id="bank-upload-title" type="text" name="title" required maxlength="255" :value="upload.title" class="{{ $input }}" placeholder="mis. SOP Pengadaan Barang & Jasa">
            </div>
            <div>
                <label class="{{ $label }}" for="bank-upload-description">Deskripsi</label>
                <textarea id="bank-upload-description" name="description" rows="3" maxlength="3000" class="{{ $input }}" placeholder="Keterangan singkat isi dokumen"></textarea>
            </div>
            <div>
                <label class="{{ $label }}" for="bank-upload-file">File <span class="text-red-500">*</span></label>
                <input id="bank-upload-file" type="file" name="file" required accept="{{ $accept }}"
                    class="block w-full text-sm text-gray-700 file:mr-3 file:px-3 file:py-2 file:rounded-lg file:border-0 file:bg-emerald-50 file:text-citilinkDarkGreen file:font-bold hover:file:bg-emerald-100">
                <p class="mt-1 text-[11px] text-gray-400">{{ $typesLabel }} · maks. {{ $maxMb }} MB</p>
            </div>
            <div>
                <label class="{{ $label }}" for="bank-upload-note">Catatan versi</label>
                <input id="bank-upload-note" type="text" name="note" maxlength="500" class="{{ $input }}" placeholder="mis. Versi final bertanda tangan">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" x-on:click="$dispatch('close')" class="px-4 py-2 bg-white border border-gray-200 text-gray-700 text-xs font-semibold rounded-lg">Batal</button>
                <button type="submit" class="px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-cloud-arrow-up"></i> Upload
                </button>
            </div>
        </form>
    </x-modal>

    <!-- Ganti dokumen (versi baru) -->
    <x-modal name="bank-replace" maxWidth="lg" focusable>
        <form method="POST" :action="current?.replace_url" enctype="multipart/form-data" class="p-6 space-y-4">
            @csrf
            <div>
                <p class="text-[10px] font-bold tracking-wider text-citilinkDarkGreen uppercase">Ganti Dokumen · <span x-text="current?.category"></span></p>
                <h3 class="text-lg font-black text-gray-900" x-text="current?.title"></h3>
                <p class="text-xs text-gray-500 mt-1">File baru menjadi versi aktif. Versi sebelumnya tetap tersimpan di riwayat versi.</p>
            </div>
            <div>
                <label class="{{ $label }}" for="bank-replace-file">File pengganti <span class="text-red-500">*</span></label>
                <input id="bank-replace-file" type="file" name="file" required accept="{{ $accept }}"
                    class="block w-full text-sm text-gray-700 file:mr-3 file:px-3 file:py-2 file:rounded-lg file:border-0 file:bg-emerald-50 file:text-citilinkDarkGreen file:font-bold hover:file:bg-emerald-100">
                <p class="mt-1 text-[11px] text-gray-400">{{ $typesLabel }} · maks. {{ $maxMb }} MB</p>
            </div>
            <div>
                <label class="{{ $label }}" for="bank-replace-note">Catatan perubahan</label>
                <input id="bank-replace-note" type="text" name="note" maxlength="500" class="{{ $input }}" placeholder="mis. Revisi setelah tanggapan auditee">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" x-on:click="$dispatch('close')" class="px-4 py-2 bg-white border border-gray-200 text-gray-700 text-xs font-semibold rounded-lg">Batal</button>
                <button type="submit" class="px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-arrow-up-from-bracket"></i> Unggah Versi Baru
                </button>
            </div>
        </form>
    </x-modal>

    <!-- Pindah kategori Data Pendukung (salah unggah): file, versi & riwayat tetap -->
    <x-modal name="bank-move" maxWidth="lg" centered focusable>
        <form method="POST" :action="current?.move_url" class="p-6 space-y-4">
            @csrf @method('PATCH')
            <div>
                <p class="text-[10px] font-bold tracking-wider text-citilinkDarkGreen uppercase">Pindah Kategori Dokumen</p>
                <h3 class="text-lg font-black text-gray-900 break-words" x-text="current?.title"></h3>
                <p class="mt-1 text-xs text-gray-500">Kategori saat ini: <strong class="text-gray-700" x-text="current?.category"></strong></p>
            </div>
            <fieldset>
                <legend class="{{ $label }}">Pindahkan ke <span class="text-red-500">*</span></legend>
                <div class="space-y-2">
                    @foreach ($supportingCategories as $category)
                        <label class="flex items-start gap-3 rounded-lg border border-gray-200 px-3 py-2.5 cursor-pointer hover:border-citilinkGreen has-[:checked]:border-citilinkDarkGreen has-[:checked]:bg-emerald-50"
                            x-show="current?.category_id !== {{ $category->id }}">
                            <input type="radio" name="category_id" value="{{ $category->id }}" required class="mt-0.5 text-citilinkDarkGreen focus:ring-citilinkGreen"
                                :disabled="current?.category_id === {{ $category->id }}">
                            <span class="min-w-0">
                                <span class="block text-sm font-bold text-gray-900">{{ $category->name }}</span>
                                @if ($category->description)
                                    <span class="block text-[11px] text-gray-500">{{ $category->description }}</span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </div>
                <p class="mt-2 text-[11px] text-gray-400">File, riwayat versi, dan informasi dokumen tidak berubah; pemindahan tercatat di Activity Log.</p>
            </fieldset>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" x-on:click="$dispatch('close')" class="px-4 py-2 bg-white border border-gray-200 text-gray-700 text-xs font-semibold rounded-lg">Batal</button>
                <button type="submit" class="px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-right-left"></i> Pindahkan
                </button>
            </div>
        </form>
    </x-modal>

    <!-- Ubah informasi dokumen -->
    <x-modal name="bank-edit" maxWidth="lg" focusable>
        <form method="POST" :action="current?.update_url" class="p-6 space-y-4">
            @csrf @method('PATCH')
            <div>
                <p class="text-[10px] font-bold tracking-wider text-citilinkDarkGreen uppercase">Informasi Dokumen · <span x-text="current?.category"></span></p>
            </div>
            <div>
                <label class="{{ $label }}" for="bank-edit-title">Nama dokumen <span class="text-red-500">*</span></label>
                <input id="bank-edit-title" type="text" name="title" required maxlength="255" :value="current?.title" class="{{ $input }}">
            </div>
            <div>
                <label class="{{ $label }}" for="bank-edit-description">Deskripsi</label>
                <textarea id="bank-edit-description" name="description" rows="4" maxlength="3000" :value="current?.description || ''" class="{{ $input }}"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" x-on:click="$dispatch('close')" class="px-4 py-2 bg-white border border-gray-200 text-gray-700 text-xs font-semibold rounded-lg">Batal</button>
                <button type="submit" class="px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg">Simpan</button>
            </div>
        </form>
    </x-modal>
@endif

<!-- Riwayat versi -->
<x-modal name="bank-history" maxWidth="2xl">
    <div class="p-6">
        <div class="flex items-start justify-between gap-3 mb-4">
            <div class="min-w-0">
                <p class="text-[10px] font-bold tracking-wider text-citilinkDarkGreen uppercase">Riwayat Versi · <span x-text="current?.category"></span></p>
                <h3 class="text-lg font-black text-gray-900 break-words" x-text="current?.title"></h3>
            </div>
            <button type="button" x-on:click="$dispatch('close')" class="w-8 h-8 rounded-lg text-gray-500 hover:bg-gray-100 shrink-0" aria-label="Tutup"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <ol class="divide-y divide-gray-100 border border-gray-200 rounded-lg max-h-[60vh] overflow-y-auto">
            <template x-for="version in (current?.versions || [])" :key="version.id">
                <li class="px-4 py-3 flex flex-wrap items-start gap-3 text-xs" :class="version.active && 'bg-emerald-50/50'">
                    <span class="font-black text-citilinkDarkGreen w-8" x-text="version.label"></span>
                    <div class="flex-1 min-w-[14rem]">
                        <p class="font-semibold text-gray-900 break-all" x-text="version.file_name"></p>
                        <p class="text-gray-500 mt-0.5">
                            <span x-text="version.ext"></span> · <span x-text="version.size"></span> · <span x-text="version.date"></span> · <span x-text="version.uploader"></span>
                        </p>
                        <p class="text-gray-600 mt-0.5 italic" x-show="version.note" x-text="version.note"></p>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span x-show="version.active" class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">Aktif</span>
                        <button type="button" @click="kkpOpenFile(version.viewer)" class="px-2.5 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 font-semibold rounded-lg">
                            <i class="fa-regular fa-eye"></i> View
                        </button>
                        <a :href="version.viewer.download" class="px-2.5 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 font-semibold rounded-lg" title="Download">
                            <i class="fa-solid fa-download"></i>
                        </a>
                        @if ($canManage)
                            <template x-if="!version.active && !current?.archived">
                                <form method="POST" :action="version.activate_url" :data-confirm="'Jadikan ' + version.label + ' sebagai versi aktif?'">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="px-2.5 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-citilinkDarkGreen font-bold rounded-lg">Jadikan aktif</button>
                                </form>
                            </template>
                        @endif
                    </div>
                </li>
            </template>
        </ol>
    </div>
</x-modal>
