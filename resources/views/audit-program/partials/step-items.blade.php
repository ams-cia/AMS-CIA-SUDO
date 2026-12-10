{{-- Butir langkah kerja (III & IV), tiap butir dengan Pelaksana / Waktu / Keterangan. Di dalam x-data apProgramRows. Parameter: $rowKey, $rowLabel, $placeholder. --}}
<div class="border border-gray-200 rounded-lg p-3" data-ap-step-row="{{ $rowKey }}" data-preview-target="{{ $rowKey }}">
    <div class="flex items-center justify-between gap-2 mb-2">
        <p class="text-xs font-bold text-citilinkDarkGreen">{{ $rowLabel }}</p>
        <button type="button" @click="add('{{ $rowKey }}')" x-show="steps.{{ $rowKey }}.length < max"
            class="px-2.5 py-1 bg-emerald-50 hover:bg-emerald-100 text-citilinkDarkGreen text-[11px] font-bold rounded-md"><i class="fa-solid fa-plus mr-1"></i> Tambah Butir</button>
    </div>
    <p x-show="!steps.{{ $rowKey }}.length" class="text-[11px] text-gray-400">Belum ada butir. Klik <strong>Tambah Butir</strong> untuk menambahkan langkah kerja.</p>
    <template x-for="(item, index) in steps.{{ $rowKey }}" :key="item.key">
        <div class="mt-2 border border-gray-100 bg-gray-50/60 rounded-lg p-3">
            <div class="flex items-start gap-2">
                <span class="mt-2 w-5 shrink-0 text-xs font-bold text-gray-500" x-text="(index + 1) + '.'"></span>
                {{-- Editor rich text (TinyMCE + penggaris) dipasang saat butir tampil; isi disalin ke textarea (x-model) --}}
                <div class="flex-1 min-w-0 ap-editor">
                    <textarea :id="'ap-step-' + item.key" :name="`program_rows[{{ $rowKey }}][items][${index}][text]`" x-model="item.text" rows="2" data-ap-editor data-compact
                        x-init="$nextTick(() => window.amsApEditor($el))" placeholder="{{ $placeholder }}"
                        class="w-full border-gray-300 rounded-md text-sm leading-relaxed focus:border-citilinkGreen focus:ring-citilinkGreen"></textarea>
                </div>
                <button type="button" @click="remove('{{ $rowKey }}', index)" class="mt-1.5 shrink-0 text-gray-400 hover:text-red-600" title="Hapus butir"><i class="fa-regular fa-trash-can"></i></button>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-2 pl-7">
                <div>
                    <p class="{{ $metaLabel }}">Pelaksana</p>
                    <div class="grid grid-cols-[max-content_max-content] gap-x-4 gap-y-1" data-ap-executors>
                        <template x-for="executor in executors" :key="executor">
                            <label class="inline-flex items-center gap-1.5 text-xs text-gray-700">
                                <input type="checkbox" :name="`program_rows[{{ $rowKey }}][items][${index}][pelaksana][]`" :value="executor" x-model="item.pelaksana"
                                    class="rounded border-gray-300 text-citilinkDarkGreen focus:ring-citilinkGreen"> <span x-text="executor"></span>
                            </label>
                        </template>
                    </div>
                </div>
                <div>
                    <label class="{{ $metaLabel }}">Waktu</label>
                    <input type="text" :name="`program_rows[{{ $rowKey }}][items][${index}][waktu]`" x-model="item.waktu" maxlength="255" class="{{ $metaInput }}">
                    <p class="mt-1 text-[10px] text-gray-400">{{ $waktuHint }}</p>
                </div>
                <div>
                    <label class="{{ $metaLabel }}">Keterangan</label>
                    <input type="text" :name="`program_rows[{{ $rowKey }}][items][${index}][keterangan]`" x-model="item.keterangan" maxlength="1000" class="{{ $metaInput }}">
                </div>
            </div>
        </div>
    </template>
</div>
