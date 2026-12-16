{{-- Form tambah & ubah SPT. Saat ubah, controller mengirim $spt (Administrator). --}}
@php $editing = isset($spt); @endphp
<x-app-layout form3d>
    <x-slot name="header">
        Surat Perintah Tugas
    </x-slot>

    <x-feature-banner
        badge="FORMULIR PENUGASAN AUDIT"
        :title="$editing ? 'Ubah Surat Perintah Tugas (SPT) — '.$spt->nomor_surat : 'Pembuatan Surat Perintah Tugas (SPT)'"
        icon="fa-solid fa-file-signature"
        description="Lengkapi form rincian penugasan, susunan tim auditor, serta dasar hukum untuk menerbitkan mandat resmi pelaksanaan audit internal (Standar IAM 2023)."
    >
        <x-slot name="actions">
            <a href="{{ ($editing ?? false) && ! auth()->user()->can('manage-data') ? route('spt.show', $spt) : route('spt.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Daftar SPT
            </a>
        </x-slot>
    </x-feature-banner>

    @if ($errors->any())
        <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg shadow-sm border border-red-200 text-xs">
            <p class="font-bold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Terdapat kesalahan pada form:</p>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="border-b border-gray-100 bg-gray-50 px-6 py-4 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded bg-citilinkGreen/20 text-citilinkDarkGreen flex items-center justify-center">
                    <i class="fa-solid fa-file-signature"></i>
                </div>
                <div>
                    <h3 class="font-bold text-gray-800">Formulir SPT (Form IAM 2023)</h3>
                    <p class="text-[10px] text-gray-500 uppercase tracking-widest">Dokumen Resmi Mandat Audit</p>
                </div>
            </div>
            <div class="px-3 py-1.5 bg-citilinkDarkGreen text-citilinkGreen text-xs font-black rounded-lg border border-citilinkGreen/30 uppercase tracking-wider flex items-center gap-2">
                <i class="fa-solid fa-tag text-[10px]"></i> {{ $sptType ?? 'DA-001SPT' }} - {{ $typeLabel ?? 'PKPT' }}
            </div>
        </div>

        <form action="{{ $editing ? route('spt.update', $spt) : route('spt.store') }}" method="POST" class="p-6">
            @csrf
            @if ($editing)
                @method('PUT')
            @endif
            <input type="hidden" name="tipe_spt" value="{{ $sptType ?? 'DA-001SPT' }}">
            @if ($editing && $spt->status === 'APPROVED')
                <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
                    <i class="fa-solid fa-triangle-exclamation mr-1"></i> SPT ini sudah <strong>APPROVED</strong>. Perubahan langsung berlaku pada dokumen yang sudah disetujui.
                </div>
            @endif
            @if ($auditPlan)
                <input type="hidden" name="audit_plan_id" value="{{ $auditPlan->id }}">

                <!-- Sumber draft -->
                <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50/70 px-4 py-3 flex flex-wrap items-center justify-between gap-3 text-xs text-emerald-900">
                    <div class="flex items-start gap-3 min-w-0">
                        <span class="w-8 h-8 rounded-lg bg-citilinkDarkGreen text-white flex items-center justify-center shrink-0"><i class="fa-solid fa-calendar-check"></i></span>
                        <div class="min-w-0">
                            <p class="font-extrabold">Draft dari Annual Audit {{ $auditPlan->nomor_pkpt }} — {{ $auditPlan->title }}</p>
                            <p class="text-emerald-800 mt-0.5">
                                Tipe <strong>{{ $auditPlan->typeLabel() }}</strong> → form {{ $sptType }} ·
                                Group Divisi <strong>{{ $auditPlan->division->name ?? '-' }}</strong>.
                                Tanggal dan susunan tim audit ditetapkan pada SPT ini.
                                Periksa kembali isian di bawah sebelum disimpan.
                            </p>
                        </div>
                    </div>
                    <a href="{{ route('audit-plans.show', $auditPlan) }}" target="_blank" class="shrink-0 font-bold text-citilinkDarkGreen hover:underline">Lihat Annual Audit <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i></a>
                </div>
            @endif
            
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <!-- Kolom Kiri: Rincian & Susunan Tim -->
                <div class="space-y-6">
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen mb-4 border-b pb-2"><i class="fa-solid fa-pen-nib mr-2"></i> Identitas & Periode Penugasan</h4>
                        
                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nomor Surat SPT</label>
                            <input type="text" name="nomor_surat" value="{{ old('nomor_surat', $generatedNomor ?? 'CITILINK/JKTDZQG/ST-001/' . date('Y')) }}" class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen focus:ring focus:ring-citilinkGreen text-sm font-mono font-bold" required>
                        </div>

                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Perihal / Objek Audit</label>
                            <input type="text" name="perihal" value="{{ old('perihal', $draft['perihal']) }}" class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen focus:ring focus:ring-citilinkGreen text-sm" required>
                        </div>

                        <div class="mb-4" x-data="workPeriod(@js([
                                'url' => route('workdays.end-date'),
                                'countUrl' => route('workdays.count'),
                                'days' => \App\Models\Spt::DURATION_WORK_DAYS,
                                'start' => old('tanggal_mulai', $defaultStart->toDateString()),
                                'end' => old('tanggal_selesai', $defaultEnd?->toDateString()),
                                'error' => $calendarWarning,
                                'syncTextarea' => 'memutuskan',
                            ]))">
                            <div class="grid grid-cols-3 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Surat</label>
                                    <input type="date" name="tanggal_surat" value="{{ old('tanggal_surat', $editing ? $spt->tanggal_surat?->toDateString() : date('Y-m-d')) }}" class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen text-xs" required>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Mulai</label>
                                    <input type="date" name="tanggal_mulai" x-model="start" @change="recalculate()" required
                                        class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen text-xs">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">
                                        Tanggal Selesai
                                    </label>
                                    <input type="date" name="tanggal_selesai" x-model="end" @change="endChanged()" :min="start" required
                                        title="Otomatis {{ \App\Models\Spt::DURATION_WORK_DAYS }} hari kerja dari tanggal mulai — dapat diubah bila audit di luar {{ \App\Models\Spt::DURATION_WORK_DAYS }} hari kerja"
                                        class="w-full rounded-lg shadow-sm text-xs focus:border-citilinkGreen focus:ring-citilinkGreen"
                                        :class="manual ? 'border-sky-300 bg-sky-50/50' : 'border-gray-300'">
                                </div>
                            </div>

                            @include('partials.work-period-summary', ['days' => \App\Models\Spt::DURATION_WORK_DAYS])
                        </div>

                        <div class="grid grid-cols-2 gap-4 mb-4">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Group Divisi <span class="text-red-500">*</span></label>
                                <select name="department_id" required class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen text-sm">
                                    <option value="">-- Pilih Group Divisi --</option>
                                    @foreach($departments as $dept)
                                        <option value="{{ $dept->id }}" {{ old('department_id', $draft['department_id']) == $dept->id ? 'selected' : '' }}>{{ $dept->option_label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Lokasi Penerbitan / Objek</label>
                                <input type="text" name="lokasi" value="{{ old('lokasi', $editing ? $spt->lokasi : 'Tangerang') }}" class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen text-sm" required>
                            </div>
                        </div>
                    </div>

                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen mb-4 border-b pb-2"><i class="fa-solid fa-users mr-2"></i> Susunan Tim Audit (Kepada)</h4>

                        <div class="mb-4">
                            <label for="ditugaskan_oleh" class="block text-xs font-semibold text-gray-700 mb-1">Ditugaskan Oleh</label>
                            <input id="ditugaskan_oleh" type="text" name="ditugaskan_oleh" value="{{ old('ditugaskan_oleh', $editing ? $spt->ditugaskan_oleh : '') }}" maxlength="255"
                                placeholder="Nama pejabat pemberi tugas / penanda tangan SPT" class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen text-sm">
                            <p class="mt-1 text-[10px] text-gray-400">Diisi bebas. Nama ini tampil pada bagian tanda tangan dokumen SPT.</p>
                        </div>
                        
                        @php
                            // SPT dari Annual Audit: Penanggungjawab & Penyelia ditetapkan di Annual Audit (terkunci di SPT)
                            $lockedLeads = $editing ? $spt->audit_plan_id !== null : $auditPlan !== null;
                            $leadName = fn ($id) => $id ? (\App\Models\User::withTrashed()->find($id)?->formatted_name ?? '-') : null;
                        @endphp
                        @foreach (['penanggungjawab_id' => 'Penanggungjawab', 'penyelia_id' => 'Penyelia'] as $field => $label)
                            <div class="mb-4">
                                <label class="block text-xs font-semibold text-gray-700 mb-1">{{ $label }}</label>
                                @if ($lockedLeads)
                                    <input type="hidden" name="{{ $field }}" value="{{ $draft[$field] ?? '' }}">
                                    <p class="w-full px-3 py-2 rounded-lg border border-gray-200 bg-gray-50 text-xs font-medium {{ ($draft[$field] ?? null) ? 'text-gray-700' : 'text-red-600' }}">
                                        <i class="fa-solid fa-lock text-[10px] text-gray-400 mr-1"></i>{{ $leadName($draft[$field] ?? null) ?? 'Belum ditetapkan pada Annual Audit' }}
                                    </p>
                                    <p class="mt-1 text-[10px] text-gray-400">Ditetapkan pada Annual Audit.</p>
                                @else
                                    <select name="{{ $field }}" class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen text-xs font-medium" required>
                                        <option value="">-- Pilih {{ $label }} --</option>
                                        @foreach($users as $user)
                                            <option value="{{ $user->id }}" @selected(old($field, $draft[$field] ?? null) == $user->id)>
                                                [{{ $user->employee_code }}] {{ $user->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                @endif
                            </div>
                        @endforeach

                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Ketua Tim</label>
                            <select name="ketua_tim_id" class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen text-xs font-medium">
                                <option value="">-- Pilih Ketua Tim (Opsional) --</option>
                                @foreach($users as $user)
                                    <option value="{{ $user->id }}" {{ old('ketua_tim_id', $draft['ketua_tim_id']) == $user->id ? 'selected' : '' }}>
                                        [{{ $user->employee_code }}] {{ $user->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1 flex items-center justify-between">
                                <span>Anggota Tim Audit</span>
                                <span class="text-[10px] text-citilinkDarkGreen font-extrabold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200"><i class="fa-solid fa-list-check text-[9px] mr-1"></i> Multiple Choice</span>
                            </label>
                            <div class="border border-gray-300 rounded-lg p-2.5 bg-gray-50 max-h-52 overflow-y-auto space-y-1.5 scrollbar-thin">
                                <label class="flex items-center gap-2.5 text-xs text-amber-900 cursor-pointer hover:bg-amber-100 p-1.5 rounded-md border border-amber-300 bg-amber-50 mb-2 transition">
                                    <input type="checkbox" id="no_anggota_checkbox" class="rounded text-amber-600 focus:ring-amber-500" onchange="toggleNoAnggota(this)">
                                    <span class="font-extrabold text-amber-800 bg-amber-200/70 px-1.5 py-0.5 rounded text-[11px]"><i class="fa-solid fa-ban text-[10px] mr-1"></i> OPSIONAL</span>
                                    <span class="font-bold">Tidak ada anggota tim</span>
                                </label>
                                @foreach($users as $user)
                                    <label class="flex items-center gap-2.5 text-xs text-gray-700 cursor-pointer hover:bg-white p-1.5 rounded-md border border-transparent hover:border-gray-200 transition">
                                        <input type="checkbox" name="anggota_ids[]" value="{{ $user->id }}" class="anggota-checkbox rounded text-citilinkDarkGreen focus:ring-citilinkGreen" @checked(in_array($user->id, array_map('intval', (array) old('anggota_ids', $draft['anggota_ids'] ?? []))))>
                                        <span class="font-mono font-extrabold text-citilinkDarkGreen bg-citilinkGreen/20 px-1.5 py-0.5 rounded text-[11px]">[{{ $user->employee_code }}]</span>
                                        <span class="font-semibold text-gray-900">{{ $user->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Kolom Kanan: Menimbang, Memperhatikan, Memutuskan (Untuk)
                     Setinggi kolom kiri; ketiga isian dibagi rata sehingga tepi bawahnya sejajar kotak Anggota Tim. -->
                <div class="flex flex-col">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen mb-4 border-b pb-2"><i class="fa-solid fa-gavel mr-2"></i> Menimbang, Memperhatikan, Memutuskan (Untuk)</h4>

                    <div class="flex-1 grid grid-rows-3 gap-4 mb-4 min-h-0">
                        @foreach ([
                            'menimbang' => ['Menimbang (Alasan / Latar Belakang Pemeriksaan)', $defaultMenimbang ?? ''],
                            'mengingat' => ['Memperhatikan (Dasar Regulasi & PKPT)', $defaultMengingat ?? ''],
                            'memutuskan' => ['Memutuskan / Untuk (Instruksi Tugas Audit)', $defaultMemutuskan ?? ''],
                        ] as $field => [$label, $default])
                            <div class="flex flex-col min-h-0">
                                <label for="field_{{ $field }}" class="block text-xs font-semibold text-gray-700 mb-1">{{ $label }}</label>
                                <textarea id="field_{{ $field }}" name="{{ $field }}" required
                                    class="flex-1 w-full min-h-[10rem] resize-none border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen focus:ring-citilinkGreen text-xs leading-relaxed font-sans">{{ old($field, $default) }}</textarea>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="mt-8 pt-4 border-t border-gray-100 flex items-center justify-end gap-3">
                <a href="{{ route('spt.index') }}" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-lg transition">Batal</a>
                <button type="submit" class="px-5 py-2.5 bg-citilinkDarkGreen hover:bg-[rgb(var(--ams-brand-deep2))] text-white text-sm font-semibold rounded-lg shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-check-circle"></i> {{ $editing ? 'Simpan Perubahan' : 'Simpan & Terbitkan SPT' }}
                </button>
            </div>
        </form>
    </div>

    @include('partials.work-period-script')

    <script>
        function toggleNoAnggota(noAnggotaCb) {
            const memberCbs = document.querySelectorAll('.anggota-checkbox');
            if (noAnggotaCb.checked) {
                memberCbs.forEach(cb => {
                    cb.checked = false;
                });
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.anggota-checkbox').forEach(cb => {
                cb.addEventListener('change', function() {
                    if (this.checked) {
                        const noAnggotaCb = document.getElementById('no_anggota_checkbox');
                        if (noAnggotaCb) {
                            noAnggotaCb.checked = false;
                        }
                    }
                });
            });
        });
    </script>
</x-app-layout>
