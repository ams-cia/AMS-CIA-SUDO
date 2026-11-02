@use('App\Models\Department')
<x-app-layout>
    @php
        $inputClass = 'w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen';
        $labelClass = 'block text-xs font-semibold text-gray-700 mb-1';
    @endphp

    <x-feature-banner
        badge="BACKEND · PERUBAHAN STRUKTUR"
        icon="fa-solid fa-code-branch"
        title="Perubahan Struktur Group Divisi"
        description="Catat ganti kode, pemekaran, peleburan / penyatuan, pindah direktorat, penonaktifan, atau pengaktifan kembali Group Divisi. Kode lama tidak ditimpa: dinonaktifkan dan ditautkan ke penggantinya, sehingga data audit lama tetap memakai kode yang berlaku saat itu."
    >
        <x-slot name="actions">
            <a href="{{ route('backend.structure-changes.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-list"></i> Riwayat Perubahan Struktur
            </a>
        </x-slot>
    </x-feature-banner>

    @if ($errors->any())
        <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-xs" role="alert">
            <p class="font-bold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Perubahan belum disimpan:</p>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('backend.structure-changes.store') }}" class="max-w-4xl space-y-5"
        x-data="structureChangeForm(@js([
            'types' => $types,
            'departments' => $departments,
            'directorates' => $directorates->map(fn ($d) => ['id' => $d->id, 'label' => $d->label])->values(),
            'manualTypes' => Department::MANUAL_TYPES,
            'type' => old('type', $defaultType),
            'fromIds' => array_map('strval', old('from_ids', $defaultFrom)),
            'directorateId' => (string) old('directorate_id', ''),
            'targets' => old('targets'),
        ]))">
        @csrf

        {{-- 1. Jenis perubahan --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
            <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen">1. Jenis Perubahan</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2" role="radiogroup" aria-label="Jenis perubahan">
                @foreach ($types as $key => $meta)
                    <label class="flex items-start gap-2 rounded-lg border p-3 cursor-pointer transition"
                        :class="type === @js($key) ? 'border-citilinkGreen bg-emerald-50/60 ring-1 ring-citilinkGreen' : 'border-gray-200 hover:bg-gray-50'">
                        <input type="radio" name="type" value="{{ $key }}" x-model="type" @change="resetTargets()" @checked(old('type', $defaultType) === $key)
                            class="mt-0.5 text-citilinkDarkGreen focus:ring-citilinkGreen">
                        <span>
                            <span class="block text-sm font-bold text-gray-900">{{ $meta['label'] }}</span>
                            <span class="block text-[11px] text-gray-500 leading-snug">{{ $meta['hint'] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </div>

        {{-- 2. Group Divisi asal --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-3" x-show="maxFrom() !== 0">
            <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen">
                2. Group Divisi Asal <span class="normal-case font-semibold text-gray-500" x-text="fromHint()"></span>
            </h3>

            {{-- Satu asal: dropdown --}}
            <template x-if="maxFrom() === 1">
                <div>
                    <select name="from_ids[]" x-model="fromIds[0]" class="{{ $inputClass }}" aria-label="Group Divisi asal">
                        <option value="">— Pilih Group Divisi aktif —</option>
                        <template x-for="d in activeDepartments()" :key="d.id">
                            <option :value="String(d.id)" x-text="optionLabel(d)" :selected="fromIds[0] === String(d.id)"></option>
                        </template>
                    </select>
                </div>
            </template>

            {{-- Banyak asal: centang --}}
            <template x-if="maxFrom() !== 1">
                <div class="space-y-2">
                    <input type="search" x-model="fromSearch" placeholder="Cari kode / nama Group Divisi..." class="{{ $inputClass }} max-w-sm">
                    <div class="max-h-64 overflow-y-auto border border-gray-100 rounded-lg divide-y divide-gray-100">
                        <template x-for="d in activeDepartments().filter(d => matchesSearch(d, fromSearch))" :key="d.id">
                            <label class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-gray-50 cursor-pointer">
                                <input type="checkbox" name="from_ids[]" :value="String(d.id)" x-model="fromIds" class="rounded text-citilinkDarkGreen focus:ring-citilinkGreen">
                                <span x-text="optionLabel(d)"></span>
                            </label>
                        </template>
                    </div>
                    <p class="text-[11px] text-gray-500" x-text="fromIds.length + ' dipilih'"></p>
                </div>
            </template>

            <template x-if="type === 'move' && fromDepartments().length">
                <p class="text-xs text-gray-600">Direktorat saat ini: <strong x-text="fromDepartments()[0].directorate || 'Belum ditetapkan'"></strong></p>
            </template>
        </div>

        {{-- Pindah direktorat: direktorat tujuan --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-3" x-show="type === 'move' || type === 'reactivate'">
            <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen" x-text="type === 'move' ? '3. Direktorat Tujuan' : 'Direktorat (opsional)'"></h3>
            <select name="directorate_id" x-model="directorateId" class="{{ $inputClass }}" aria-label="Direktorat tujuan">
                <option value="" x-text="type === 'move' ? '— Pilih Direktorat tujuan —' : '— Tetap seperti sebelumnya —'"></option>
                <template x-for="d in directorates" :key="d.id">
                    <option :value="String(d.id)" x-text="d.label" :selected="directorateId === String(d.id)"></option>
                </template>
            </select>
        </div>

        {{-- 3. Group Divisi tujuan --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4" x-show="maxTo() !== 0">
            <div class="flex items-center justify-between gap-3">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen">
                    <span x-text="type === 'reactivate' ? '2' : '3'"></span>. Group Divisi Tujuan <span class="normal-case font-semibold text-gray-500" x-text="toHint()"></span>
                </h3>
                <button type="button" x-show="maxTo() === null" @click="addTarget()"
                    class="px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-xs font-bold rounded-lg"><i class="fa-solid fa-plus mr-1"></i>Tambah Tujuan</button>
            </div>

            <template x-for="(target, index) in targets" :key="index">
                <div class="rounded-lg border border-gray-200 p-4 space-y-3">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="text-xs font-bold text-gray-700" x-text="'Tujuan ' + (index + 1)"></span>
                        <template x-if="type !== 'reactivate' && type !== 'rename'">
                            <div class="flex gap-1 text-[11px]">
                                <button type="button" @click="target.mode = 'new'" class="px-2.5 py-1 rounded-md font-semibold"
                                    :class="target.mode === 'new' ? 'bg-citilinkDarkGreen text-white' : 'bg-gray-100 text-gray-600'">Kode baru</button>
                                <button type="button" @click="target.mode = 'existing'" class="px-2.5 py-1 rounded-md font-semibold"
                                    :class="target.mode === 'existing' ? 'bg-citilinkDarkGreen text-white' : 'bg-gray-100 text-gray-600'">Group Divisi yang sudah ada</button>
                            </div>
                        </template>
                        <button type="button" x-show="maxTo() === null && targets.length > minTo()" @click="targets.splice(index, 1)"
                            class="ml-auto text-[11px] font-bold text-red-600 hover:underline">Hapus</button>
                    </div>
                    <input type="hidden" :name="'targets[' + index + '][mode]'" :value="target.mode">

                    {{-- Group Divisi yang sudah ada (diaktifkan bila nonaktif) --}}
                    <template x-if="target.mode === 'existing'">
                        <div>
                            <select :name="'targets[' + index + '][department_id]'" x-model="target.department_id" class="{{ $inputClass }}">
                                <option value="" x-text="type === 'reactivate' ? '— Pilih Group Divisi nonaktif —' : '— Pilih Group Divisi —'"></option>
                                <template x-for="d in targetCandidates()" :key="d.id">
                                    <option :value="String(d.id)" x-text="optionLabel(d)" :selected="target.department_id === String(d.id)"></option>
                                </template>
                            </select>
                            <p class="mt-1 text-[10px] text-gray-400">Group Divisi nonaktif yang dipilih akan diaktifkan kembali dengan kode yang sama.</p>
                        </div>
                    </template>

                    {{-- Kode baru --}}
                    <template x-if="target.mode === 'new'">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="{{ $labelClass }}">Kode baru <span class="text-red-500">*</span></label>
                                <input type="text" :name="'targets[' + index + '][code]'" x-model="target.code" maxlength="20" placeholder="mis. JKTWFQG" class="{{ $inputClass }} font-mono uppercase">
                            </div>
                            <div>
                                <label class="{{ $labelClass }}">Direktorat</label>
                                <select :name="'targets[' + index + '][directorate_id]'" x-model="target.directorate_id" class="{{ $inputClass }}">
                                    <option value="">— Sama dengan asal —</option>
                                    <template x-for="d in directorates" :key="d.id">
                                        <option :value="String(d.id)" x-text="d.label" :selected="target.directorate_id === String(d.id)"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="{{ $labelClass }}">Nama Group Divisi <span class="text-red-500">*</span></label>
                                <input type="text" :name="'targets[' + index + '][name]'" x-model="target.name" maxlength="255" class="{{ $inputClass }}">
                            </div>
                            <div>
                                <label class="{{ $labelClass }}">Pejabat</label>
                                <input type="text" :name="'targets[' + index + '][position]'" x-model="target.position" maxlength="255" class="{{ $inputClass }}">
                            </div>
                            <input type="hidden" :name="'targets[' + index + '][manual_type]'" :value="target.manual_type || 'Soft Copy'">
                        </div>
                    </template>
                </div>
            </template>
        </div>

        {{-- Dasar perubahan --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
            <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen">Dasar Perubahan</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="effective_date" class="{{ $labelClass }}">Tanggal Efektif <span class="text-red-500">*</span></label>
                    <input id="effective_date" type="date" name="effective_date" value="{{ old('effective_date', now()->toDateString()) }}" required class="{{ $inputClass }}">
                </div>
                <div>
                    <label for="decree_number" class="{{ $labelClass }}">No. SK</label>
                    <input id="decree_number" type="text" name="decree_number" value="{{ old('decree_number') }}" maxlength="150" placeholder="mis. CITILINK/JKTDZQG/SK-012/2026" class="{{ $inputClass }}">
                </div>
            </div>
            <div class="rounded-lg border border-amber-200 bg-amber-50/60 p-4">
                <label for="note" class="{{ $labelClass }}">Catatan <span class="text-red-500">*</span></label>
                <textarea id="note" name="note" rows="3" maxlength="2000" required placeholder="mis. Treasury dipindah dari JKTDFQG ke JKTWFQG sesuai reorganisasi Direktorat Keuangan."
                    class="{{ $inputClass }}">{{ old('note') }}</textarea>
                <p class="mt-1 text-[10px] text-gray-500">Wajib. Tercatat di riwayat setiap Group Divisi yang terdampak bersama nama Anda dan waktu penyimpanan.</p>
            </div>
        </div>

        <div class="flex justify-end gap-3">
            <a href="{{ route('backend.departments.index') }}" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-lg">Batal</a>
            <button class="px-5 py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-lg shadow-md flex items-center gap-2"
                onclick="return confirm('Simpan perubahan struktur ini? Group Divisi asal akan dinonaktifkan / dipindahkan sesuai jenis perubahan.')">
                <i class="fa-solid fa-floppy-disk"></i> Simpan Perubahan Struktur
            </button>
        </div>
    </form>

    <script>
        window.structureChangeForm = function (config) {
            return {
                types: config.types,
                departments: config.departments,
                directorates: config.directorates,
                type: config.type,
                fromIds: config.fromIds,
                fromSearch: '',
                directorateId: config.directorateId,
                targets: [],
                init() {
                    if (Array.isArray(config.targets) && config.targets.length) {
                        this.targets = config.targets.map(t => this.blankTarget(t.mode, t));
                    } else {
                        this.resetTargets();
                    }
                    // Perubahan Struktur dibuka dari Group Divisi nonaktif: langsung pilih sebagai tujuan aktif kembali
                    if (this.type === 'reactivate' && this.fromIds.length && !this.targets[0].department_id) {
                        this.targets[0].department_id = this.fromIds[0];
                        this.fromIds = [];
                    }
                    this.$watch('fromIds', () => this.prefillFromSource());
                },
                minFrom() { return this.types[this.type].from[0]; },
                maxFrom() { return this.types[this.type].from[1]; },
                minTo() { return this.types[this.type].to[0]; },
                maxTo() { return this.types[this.type].to[1]; },
                rangeHint(min, max) {
                    if (max === 1) return '(pilih satu)';
                    return max === null ? '(minimal ' + min + ')' : '';
                },
                fromHint() { return this.rangeHint(this.minFrom(), this.maxFrom()); },
                toHint() { return this.rangeHint(this.minTo(), this.maxTo()); },
                blankTarget(mode, values = {}) {
                    return {
                        mode: mode,
                        department_id: values.department_id ? String(values.department_id) : '',
                        code: values.code || '',
                        name: values.name || '',
                        position: values.position || '',
                        manual_type: values.manual_type || 'Soft Copy',
                        directorate_id: values.directorate_id ? String(values.directorate_id) : '',
                    };
                },
                resetTargets() {
                    const mode = this.type === 'reactivate' ? 'existing' : 'new';
                    const count = this.maxTo() === 0 ? 0 : Math.max(this.minTo(), 1);
                    this.targets = Array.from({ length: count }, () => this.blankTarget(mode));
                    if (this.maxFrom() === 1 && this.fromIds.length > 1) this.fromIds = this.fromIds.slice(0, 1);
                    if (this.maxFrom() === 0) this.fromIds = [];
                    this.prefillFromSource();
                },
                addTarget() {
                    this.targets.push(this.blankTarget('new'));
                },
                // Ganti kode: nama & pejabat baru default dari Group Divisi asal
                prefillFromSource() {
                    const source = this.fromDepartments()[0];
                    if (this.type !== 'rename' || !source || !this.targets[0]) return;
                    this.targets[0].name ||= source.name;
                    this.targets[0].position ||= source.position || '';
                    this.targets[0].manual_type = source.manual_type || 'Soft Copy';
                },
                fromDepartments() {
                    return this.departments.filter(d => this.fromIds.includes(String(d.id)));
                },
                activeDepartments() {
                    return this.departments.filter(d => d.active);
                },
                targetCandidates() {
                    if (this.type === 'reactivate') return this.departments.filter(d => !d.active);
                    return this.departments.filter(d => !this.fromIds.includes(String(d.id)));
                },
                optionLabel(d) {
                    return d.code + ' — ' + d.name + (d.directorate ? ' (' + d.directorate + ')' : '') + (d.active ? '' : ' · Nonaktif');
                },
                matchesSearch(d, q) {
                    q = (q || '').trim().toLowerCase();
                    return !q || (d.code + ' ' + d.name).toLowerCase().includes(q);
                },
            };
        };
    </script>
</x-app-layout>
