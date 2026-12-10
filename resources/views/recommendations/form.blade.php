@use('App\Models\Recommendation')
<x-app-layout form3d>
    @php
        $editing = $recommendation->exists;
        $inputClass = 'w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen';
        $levelClasses = [
            'Extreme' => 'border-red-500 bg-red-50 text-red-700',
            'High' => 'border-orange-400 bg-orange-50 text-orange-700',
            'Medium' => 'border-amber-400 bg-amber-50 text-amber-800',
            'Low' => 'border-green-500 bg-green-50 text-green-700',
        ];
        $findingData = $findings->mapWithKeys(fn ($f) => [$f->id => [
            'code' => $f->nomor_dts ?? '-',
            'title' => $f->title,
            'department' => $f->department->name ?? '-',
            'risk' => Recommendation::SEVERITY_MAP[$f->severity] ?? 'Medium',
            'recommendation' => $f->plainText('rekomendasi'),
            'target' => $f->target_selesai?->toDateString(),
            'pic' => $f->pic ?: ($f->department->position ?? 'Pimpinan '.($f->department->name ?? 'Group Divisi')),
            'status' => $f->status,
            'count' => $f->recommendations_count,
        ]]);
        $config = [
            'editing' => $editing,
            'findings' => $findingData,
            'findingId' => (string) old('finding_id', $recommendation->finding_id ?? ''),
            'fields' => [
                'recommendation' => old('recommendation', $recommendation->recommendation ?? ''),
                'priority' => old('priority', $recommendation->priority ?? ''),
                'pic' => old('pic', $recommendation->pic ?? ''),
                'target_date' => old('target_date', $recommendation->target_date?->toDateString() ?? ''),
            ],
            'levelClasses' => $levelClasses,
        ];
    @endphp

    <x-feature-banner
        badge="MONITORING TINDAK LANJUT"
        icon="fa-regular fa-lightbulb"
        :title="$editing ? 'Edit Rekomendasi '.$recommendation->rec_code : 'New Recommendation'"
        description="Rekomendasi disusun atas temuan audit (DTS). Group Divisi dan tingkat risiko mengikuti temuan terkait; PIC dan target menjadi dasar pemantauan tindak lanjut."
    >
        <x-slot name="actions">
            <a href="{{ $editing ? route('recommendations.show', $recommendation) : route('recommendations.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </x-slot>
    </x-feature-banner>

    @if ($errors->any())
        <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-xs">
            <p class="font-bold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Terdapat kesalahan pada form:</p>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($findings->isEmpty())
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm py-14 text-center">
            <i class="fa-solid fa-magnifying-glass-chart text-3xl text-gray-300 mb-3 block"></i>
            <p class="text-sm font-bold text-gray-700">Belum ada Daftar Temuan Sementara</p>
            <p class="text-xs text-gray-500 mt-1">Rekomendasi disusun atas temuan audit (DTS). DTS terbentuk otomatis dari Judul KKP yang memuat temuan.</p>
            <a href="{{ route('working-papers.index') }}" class="mt-3 inline-block text-xs font-bold text-citilinkDarkGreen hover:underline">Buka Kertas Kerja Pemeriksaan (KKP)</a>
        </div>
    @else
        <form method="POST" action="{{ $editing ? route('recommendations.update', $recommendation) : route('recommendations.store') }}"
            x-data="recommendationForm(@js($config))" class="grid grid-cols-1 xl:grid-cols-[1fr_22rem] gap-6 items-start">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div class="space-y-6">
                <!-- Finding terkait -->
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-magnifying-glass-chart mr-2"></i> Finding Terkait</h3>
                    <div>
                        <label for="finding_id" class="block text-xs font-semibold text-gray-700 mb-1">Temuan Audit (DTS) <span class="text-red-500">*</span></label>
                        <select id="finding_id" name="finding_id" x-model="findingId" @change="applyFinding()" required :disabled="editing" class="{{ $inputClass }} disabled:bg-gray-100">
                            <option value="">-- Pilih Temuan --</option>
                            @foreach ($findings as $finding)
                                <option value="{{ $finding->id }}">{{ $finding->nomor_dts ?? '-' }} — {{ $finding->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <template x-if="current">
                        <div class="space-y-2">
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs bg-gray-50 border border-gray-100 rounded-lg px-4 py-3">
                                <div><p class="text-gray-400">Group Divisi</p><p class="font-semibold text-gray-800" x-text="current.department"></p></div>
                                <div><p class="text-gray-400">Risk (severity temuan)</p>
                                    <span class="inline-flex mt-0.5 px-1.5 py-0.5 rounded border text-[11px] font-bold" :class="levelClasses[current.risk]" x-text="current.risk"></span>
                                </div>
                                <div><p class="text-gray-400">Status Temuan</p><p class="font-semibold text-gray-800" x-text="current.status"></p></div>
                            </div>
                            <p x-show="!editing && current.count > 0" class="text-[11px] text-amber-700">
                                <i class="fa-solid fa-circle-info"></i> Temuan ini sudah memiliki <strong x-text="current.count"></strong> rekomendasi. Tambahkan hanya bila ada rekomendasi lain yang berbeda.
                            </p>
                        </div>
                    </template>
                </div>

                <!-- Rekomendasi -->
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-regular fa-lightbulb mr-2"></i> Rekomendasi</h3>
                    <div>
                        <label for="recommendation" class="block text-xs font-semibold text-gray-700 mb-1">Rekomendasi <span class="text-red-500">*</span></label>
                        <textarea id="recommendation" name="recommendation" rows="5" x-model="fields.recommendation" required maxlength="5000" class="{{ $inputClass }} leading-relaxed"
                            placeholder="Rekomendasi perbaikan kepada Group Divisi — default diambil dari unsur REKOMENDASI temuan."></textarea>
                    </div>

                    <div>
                        <p class="text-xs font-semibold text-gray-700 mb-1">Priority <span class="text-red-500">*</span></p>
                        <div class="flex flex-wrap gap-2">
                            @foreach (Recommendation::LEVELS as $level)
                                <label class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border cursor-pointer text-sm font-semibold transition"
                                    :class="fields.priority === '{{ $level }}' ? levelClasses['{{ $level }}'] : 'border-gray-200 text-gray-600'">
                                    <input type="radio" name="priority" value="{{ $level }}" x-model="fields.priority" required class="sr-only">
                                    {{ $level }}
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-1 text-[10px] text-gray-400">Default mengikuti tingkat risiko temuan.</p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="pic" class="block text-xs font-semibold text-gray-700 mb-1">PIC (Penanggung Jawab Group Divisi) <span class="text-red-500">*</span></label>
                            <input id="pic" type="text" name="pic" x-model="fields.pic" required maxlength="255" placeholder="mis. VP Flight Operations" class="{{ $inputClass }}">
                            <p class="mt-1 text-[10px] text-gray-400">Jabatan pejabat Group Divisi yang bertanggung jawab menindaklanjuti.</p>
                        </div>
                        <div>
                            <label for="target_date" class="block text-xs font-semibold text-gray-700 mb-1">Target Penyelesaian <span class="text-red-500">*</span></label>
                            <input id="target_date" type="date" name="target_date" x-model="fields.target_date" required class="{{ $inputClass }}">
                            <p class="mt-1 text-[10px] text-gray-400">Default mengikuti target selesai action plan temuan. Lewat target → Overdue.</p>
                        </div>
                    </div>

                    <div>
                        <label for="action_plan" class="block text-xs font-semibold text-gray-700 mb-1">Rencana Aksi / Tanggapan Manajemen</label>
                        <textarea id="action_plan" name="action_plan" rows="3" maxlength="5000" class="{{ $inputClass }} leading-relaxed"
                            placeholder="Rencana aksi yang disepakati Group Divisi (opsional).">{{ old('action_plan', $recommendation->action_plan) }}</textarea>
                    </div>
                </div>
            </div>

            <aside class="xl:sticky xl:top-0 space-y-4">
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4">
                    <div>
                        <p class="text-xs text-gray-500">Rec ID</p>
                        <p class="font-mono font-black text-citilinkDarkGreen">{{ $previewCode }}</p>
                        @unless ($editing)
                            <p class="text-[10px] text-gray-400">Dibuat otomatis (REC-tahun-nomor urut).</p>
                        @endunless
                    </div>

                    @if ($editing)
                        <div>
                            <p class="text-xs text-gray-500">Status</p>
                            <p class="text-sm font-bold text-gray-800">{{ $recommendation->display_status }}</p>
                        </div>
                    @else
                        <div>
                            <p class="text-xs font-semibold text-gray-700 mb-1">Status Awal</p>
                            @foreach (['Open' => 'Belum ditindaklanjuti', 'In Progress' => 'Group Divisi sudah mulai menindaklanjuti'] as $status => $label)
                                <label class="flex items-center gap-2 text-sm py-1 whitespace-nowrap">
                                    <input type="radio" name="status" value="{{ $status }}" @checked(old('status', 'Open') === $status) class="text-citilinkDarkGreen focus:ring-citilinkGreen">
                                    {{ $status }} <span class="text-xs text-gray-400">— {{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="bg-emerald-50 border border-emerald-100 rounded-xl p-4 text-[11px] text-emerald-900 space-y-1.5">
                    <p class="font-bold"><i class="fa-solid fa-circle-info mr-1"></i> Alur Rekomendasi</p>
                    <p><strong>Open</strong> → <strong>In Progress</strong> → <strong>Closed</strong> (diverifikasi auditor dengan bukti penyelesaian).</p>
                    <p><strong>Overdue</strong> otomatis bila belum Closed melewati target.</p>
                    <p>Temuan (DTS) ikut Closed ketika seluruh rekomendasinya Closed.</p>
                </div>

                <button type="submit" class="w-full py-3 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-xl shadow-md flex items-center justify-center gap-2">
                    <i class="fa-solid fa-floppy-disk"></i> {{ $editing ? 'Simpan Perubahan' : 'Simpan Rekomendasi' }}
                </button>
                <a href="{{ $editing ? route('recommendations.show', $recommendation) : route('recommendations.index') }}" class="block text-center text-xs font-semibold text-gray-500 hover:text-gray-700">Batal</a>
            </aside>
        </form>

        <script>
            window.recommendationForm = function (config) {
                return {
                    editing: config.editing,
                    findings: config.findings,
                    findingId: config.findingId,
                    fields: config.fields,
                    levelClasses: config.levelClasses,
                    auto: {},

                    init() {
                        if (!this.editing) this.applyFinding();
                    },

                    get current() {
                        return this.findings[this.findingId] || null;
                    },

                    // Isi otomatis hanya jika kolom kosong atau masih berisi nilai otomatis sebelumnya
                    prefill(field, value) {
                        if (!value) return;
                        const now = this.fields[field];
                        if (!now || now === this.auto[field]) {
                            this.fields[field] = value;
                            this.auto[field] = value;
                        }
                    },

                    applyFinding() {
                        const f = this.current;
                        if (!f) return;
                        this.prefill('recommendation', f.recommendation);
                        this.prefill('priority', f.risk);
                        this.prefill('pic', f.pic);
                        this.prefill('target_date', f.target);
                    },
                };
            };
        </script>
    @endif
</x-app-layout>
