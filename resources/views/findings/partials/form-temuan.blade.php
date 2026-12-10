{{--
    Satu kartu temuan pada form Edit DTS (seluruh temuan dalam satu DTS dalam satu form).
    Nama input berawalan findings[{id}] dan disimpan sekaligus lewat tombol "Simpan Semua".
    Kartu dapat dibuka / ditutup; temuan yang tidak dapat diubah (sudah lewat tahap DTS) tampil hanya-baca.

    $item   : temuan (Finding) beserta section.paper, divisions, directorates, attachments
    $number : nomor urut temuan dalam DTS (TEMUAN NO.)
    Variabel bersama dari findings/form: $inputClass, $sheetInput, $levelClasses, $team, $departments, $directorateOptions,
    $divisionOptions, $fundingOptions, $classificationOptions, $riskOptions, $analysisFields, $hints, $positions
--}}
@use('App\Models\Finding')
@php
    $id = $item->id;
    $prefix = "findings[{$id}]";
    $n = fn (string $field) => "{$prefix}[{$field}]";
    $old = fn (string $field, $default = null) => old("findings.{$id}.{$field}", $default);
    $fid = fn (string $field) => "f{$id}-{$field}";
    $canEditItem = $item->canEdit(auth()->user());
    $section = $item->section;
    $kkpLocked = ! $item->isKkpApproved();
    $lockAttr = $kkpLocked ? 'readonly' : '';
    $lockClass = $kkpLocked ? 'bg-gray-50 text-gray-600 cursor-not-allowed' : '';
    $lockNote = 'Mengikuti KKP — ubah lewat Isi / Edit KKP selama Judul KKP belum disetujui Ketua Tim.';
    $attachments = $item->attachments->groupBy('finding_section');
    $fields = ['title', 'kondisi', 'kriteria', 'sebab', 'akibat', 'rekomendasi', 'tanggapan_auditee', 'rencana_tindak_lanjut', 'kesimpulan_temuan', 'kesimpulan_rekomendasi', 'pic', 'classification', 'audit_funding'];
    $config = [
        'fields' => collect($fields)->mapWithKeys(fn ($f) => [$f => (string) $old($f, $item->{$f} ?? '')])->all() + [
            'department_id' => (string) $old('department_id', $item->department_id ?? ''),
            'assigned_to' => (string) $old('assigned_to', $item->assigned_to ?? ''),
            'severity' => $old('severity', $item->severity ?? 'MEDIUM'),
            // Nilai bulat tampil tanpa ",00"
            'potensi_exposure' => (string) $old('potensi_exposure', $item->potensi_exposure !== null ? rtrim(rtrim((string) $item->potensi_exposure, '0'), '.') : ''),
        ],
        'levelClasses' => $levelClasses,
        'positions' => $positions,
    ];
    $selectedDivisions = array_map('strval', (array) $old('division_ids', $item->divisions->pluck('id')->all()));
    $selectedDirectorates = array_map('strval', (array) $old('directorate_ids', $item->directorates->pluck('id')->all()));
    $hasErrors = collect($errors->keys())->contains(fn ($key) => str_starts_with($key, "findings.{$id}."));
    $step = 0;
    $stepBadge = 'w-6 h-6 rounded-full bg-citilinkDarkGreen text-white text-[11px] font-bold flex items-center justify-center shrink-0';
    $stepLabel = 'text-sm font-bold text-gray-900';
@endphp

<div class="dts-card bg-white rounded-xl border shadow-sm overflow-hidden {{ $hasErrors ? 'border-red-300' : 'border-gray-200' }}" data-dts-fields data-temuan="{{ $item->nomor_dts }}" data-temuan-id="{{ $id }}" style="scroll-margin-top: 5rem"
    x-init="@js($hasErrors) && ! isOpen({{ $id }}) && toggle({{ $id }})">
    {{-- Kepala kartu: klik untuk membuka / menutup --}}
    <button type="button" @click="toggle({{ $id }})" :aria-expanded="isOpen({{ $id }})"
        class="dts-card-head w-full flex flex-wrap items-center justify-between gap-3 px-6 py-3 bg-[#1f7a3c] text-white text-left">
        <span class="flex items-center gap-3 min-w-0">
            <i class="fa-solid fa-chevron-right text-xs transition-transform" :style="isOpen({{ $id }}) ? 'transform: rotate(90deg)' : ''"></i>
            <span class="text-sm font-bold uppercase tracking-wide whitespace-nowrap">Temuan No. {{ $number }}</span>
            <span class="text-sm font-semibold truncate">{{ $item->title }}</span>
        </span>
        <span class="flex flex-wrap items-center gap-2 text-[11px] font-semibold">
            <span class="px-2 py-0.5 rounded-md {{ $kkpLocked ? 'bg-amber-100 text-amber-800' : 'bg-white/20 text-white' }}">{{ $kkpLocked ? ($section?->review_status_label ?? 'KKP belum disetujui') : 'KKP disetujui' }}</span>
            <span class="px-2 py-0.5 rounded-md bg-white/15">{{ $item->dts_stage }}</span>
            <span>Kode Temuan: <span class="font-mono">{{ $item->nomor_dts }}</span></span>
        </span>
    </button>

    <div x-show="isOpen({{ $id }})" x-cloak>
        @unless ($canEditItem)
            <div class="p-6 text-xs text-gray-600">
                <i class="fa-solid fa-lock mr-1 text-gray-400"></i> Temuan ini pada tahap <strong>{{ $item->dts_stage }}</strong> dan tidak dapat diubah dari form ini.
                <a href="{{ route('findings.show', $item) }}" class="ml-1 font-bold text-citilinkDarkGreen hover:underline">Lihat temuan</a>
            </div>
        @else
            <div x-data="findingForm(@js($config))" class="p-6 space-y-6">
                @if ($kkpLocked)
                    <div class="bg-amber-50 border border-amber-200 border-l-4 border-l-amber-500 p-3 rounded-lg text-amber-900 text-xs" data-draft-dts-banner>
                        <p class="font-extrabold"><i class="fa-solid fa-file-pen mr-1"></i> DRAFT DTS — KKP atas temuan ini belum disetujui Ketua Tim</p>
                        <p class="mt-0.5">Judul dan uraian temuan (Kondisi, Kriteria, Sebab, Akibat, Rekomendasi) mengikuti KKP. Kolom DTS lainnya dapat dilengkapi sekarang.</p>
                    </div>
                @endif

                {{-- Sumber KKP, penyusun, Audit Finding, Unit / Divisi Auditee --}}
                <div class="dts-meta grid grid-cols-1 lg:grid-cols-2 gap-4 bg-gray-50 border border-gray-100 rounded-lg p-4">
                    <div data-dts-source>
                        <p class="block text-xs font-semibold text-gray-700 mb-1">Sumber Kertas Kerja (KKP)</p>
                        @if ($section && $section->paper)
                            <a href="{{ route('working-papers.show', $section->paper) }}" class="block bg-white border border-gray-100 rounded-lg px-3 py-2 text-xs hover:border-citilinkGreen">
                                <span class="font-mono font-bold text-citilinkDarkGreen">{{ $section->paper->wp_code }} · KKP {{ $section->position }}</span>
                                <span class="block font-semibold text-gray-800">{{ $section->title }}</span>
                                <span class="block mt-0.5 {{ $section->isApproved() ? 'text-emerald-700' : 'text-amber-700' }} font-semibold">{{ $section->review_status_label }}</span>
                            </a>
                        @else
                            <p class="text-xs text-gray-400">Temuan lama tanpa Judul KKP.</p>
                        @endif
                    </div>
                    <div>
                        <label for="{{ $fid('department_id') }}" class="block text-xs font-semibold text-gray-700 mb-1">Unit / Divisi Auditee <span class="text-red-500">*</span></label>
                        <select id="{{ $fid('department_id') }}" name="{{ $n('department_id') }}" x-model="fields.department_id" @change="applyDepartment()" class="{{ $inputClass }}">
                            <option value="">-- Pilih Group Divisi Auditee --</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department->id }}">{{ $department->option_label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="{{ $fid('assigned_to') }}" class="block text-xs font-semibold text-gray-700 mb-1">Disusun oleh</label>
                        <select id="{{ $fid('assigned_to') }}" name="{{ $n('assigned_to') }}" x-model="fields.assigned_to" class="{{ $inputClass }}">
                            <option value="">-- Pilih dari tim SPT --</option>
                            @foreach ($team as $member)
                                <option value="{{ $member['id'] }}">{{ $member['name'] }}{{ ! empty($member['code']) ? ' ('.$member['code'].')' : '' }} — {{ implode(' · ', $member['roles']) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="{{ $fid('audit_funding') }}" class="block text-xs font-semibold text-gray-700 mb-1">Audit Finding</label>
                        <select id="{{ $fid('audit_funding') }}" name="{{ $n('audit_funding') }}" x-model="fields.audit_funding" class="{{ $inputClass }}">
                            <option value="">-- Pilih Audit Finding --</option>
                            @foreach ($fundingOptions as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-[10px] text-gray-400">Sumber pendanaan pelaksanaan audit.</p>
                    </div>
                </div>

                {{-- 1. Judul Temuan --}}
                <div class="flex gap-3 dts-step">
                    <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                    <div class="flex-1 min-w-0">
                        <label for="{{ $fid('title') }}" class="{{ $stepLabel }}">Judul Temuan <span class="text-red-500">*</span></label>
                        <input id="{{ $fid('title') }}" type="text" name="{{ $n('title') }}" x-model="fields.title" maxlength="255" placeholder="Judul temuan" {{ $lockAttr }} class="{{ $inputClass }} {{ $lockClass }} mt-1 font-bold">
                        @if ($kkpLocked) <p class="mt-1 text-[10px] text-amber-700"><i class="fa-solid fa-lock mr-0.5"></i> {{ $lockNote }}</p> @endif
                    </div>
                </div>

                {{-- 2. Direktorat --}}
                <div class="flex gap-3 dts-step">
                    <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                    <div class="flex-1 min-w-0">
                        <label for="{{ $fid('directorate_ids') }}" class="{{ $stepLabel }}">Direktorat</label>
                        <div class="mt-1">
                            @include('findings.partials.multi-select', [
                                'name' => $n('directorate_ids'), 'id' => $fid('directorate_ids'), 'options' => $directorateOptions,
                                'selected' => $selectedDirectorates, 'placeholder' => '-- Pilih Direktorat (boleh lebih dari satu) --',
                            ])
                        </div>
                        <p class="mt-1 text-[10px] text-gray-400">Centang seluruh Direktorat yang berkaitan dengan temuan.</p>
                    </div>
                </div>

                {{-- 3. Group Divisi --}}
                <div class="flex gap-3 dts-step">
                    <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                    <div class="flex-1 min-w-0">
                        <label for="{{ $fid('division_ids') }}" class="{{ $stepLabel }}">Group Divisi</label>
                        <div class="mt-1">
                            @include('findings.partials.multi-select', [
                                'name' => $n('division_ids'), 'id' => $fid('division_ids'), 'options' => $divisionOptions,
                                'selected' => $selectedDivisions, 'placeholder' => '-- Pilih Group Divisi (boleh lebih dari satu) --',
                            ])
                        </div>
                        <p class="mt-1 text-[10px] text-gray-400">Centang seluruh Group Divisi yang berkaitan dengan temuan.</p>
                    </div>
                </div>

                {{-- 4. Klasifikasi Temuan --}}
                <div class="flex gap-3 dts-step">
                    <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                    <div class="flex-1 min-w-0">
                        <p class="{{ $stepLabel }}">Klasifikasi Temuan <span class="text-red-500">*</span></p>
                        <div class="mt-1 grid grid-cols-2 lg:grid-cols-4 gap-2" role="radiogroup" data-classification-options>
                            @foreach ($classificationOptions as $option)
                                <label class="flex items-center gap-2 px-3 py-2 rounded-lg border cursor-pointer text-sm transition"
                                    :class="fields.classification === @js($option) ? 'border-citilinkDarkGreen bg-emerald-50 text-citilinkDarkGreen font-bold' : 'border-gray-200 hover:border-citilinkGreen text-gray-700'">
                                    <input type="radio" name="{{ $n('classification') }}" value="{{ $option }}" x-model="fields.classification" class="text-citilinkDarkGreen focus:ring-citilinkGreen">
                                    <span>{{ $option }}</span>
                                </label>
                            @endforeach
                        </div>
                        @if ($item->process)
                            <p class="mt-1 text-[10px] text-gray-400">Proses (data lama): {{ $item->process }}</p>
                        @endif
                    </div>
                </div>

                {{-- 5–8. Kondisi, Kriteria, Sebab (+ lampiran), Akibat --}}
                @foreach ($analysisFields as $field => $label)
                    <div class="flex gap-3 dts-step">
                        <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                        <div class="flex-1 min-w-0">
                            <label for="{{ $fid($field) }}" class="{{ $stepLabel }}">{{ $label }} <span class="text-red-500">*</span></label>
                            @include('findings.partials.rich-field', ['field' => $field, 'locked' => $kkpLocked, 'placeholder' => $hints[$field]])
                            @if ($kkpLocked) <p class="mt-1 text-[10px] text-amber-700"><i class="fa-solid fa-lock mr-0.5"></i> {{ $lockNote }}</p> @endif
                            @if (isset(Finding::ATTACHMENT_SECTIONS[$field]))
                                @include('findings.partials.attachment-field', ['section' => $field, 'existing' => $attachments->get($field), 'prefix' => $prefix])
                            @endif
                        </div>
                    </div>
                @endforeach

                {{-- 9. Risk Rating --}}
                <div class="flex gap-3 dts-step">
                    <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                    <div class="flex-1 min-w-0">
                        <p class="{{ $stepLabel }}">Risk Rating <span class="text-red-500">*</span></p>
                        <div class="mt-1 grid grid-cols-1 sm:grid-cols-3 gap-2" role="radiogroup" data-risk-options>
                            @foreach ($riskOptions as $value => [$label, $hint])
                                <label class="flex items-start gap-2 px-3 py-2 rounded-lg border cursor-pointer transition"
                                    :class="fields.severity === @js($value) ? levelClasses[@js($value)] + ' font-bold' : 'border-gray-200 hover:border-citilinkGreen text-gray-700'">
                                    <input type="radio" name="{{ $n('severity') }}" value="{{ $value }}" x-model="fields.severity" class="mt-0.5 text-citilinkDarkGreen focus:ring-citilinkGreen">
                                    <span><span class="block text-sm">{{ $label }}</span><span class="block text-[10px] font-normal opacity-80">{{ $hint }}</span></span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- 10. Potensi Exposure --}}
                <div class="flex gap-3 dts-step">
                    <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                    <div class="flex-1 min-w-0">
                        <label for="{{ $fid('potensi_exposure') }}" class="{{ $stepLabel }}">Potensi Exposure (Rp)</label>
                        <div class="mt-1 flex items-center gap-2 sm:max-w-sm">
                            <span class="text-sm font-semibold text-gray-500">Rp</span>
                            <input id="{{ $fid('potensi_exposure') }}" type="number" name="{{ $n('potensi_exposure') }}" x-model="fields.potensi_exposure" min="0" step="0.01" placeholder="0" class="{{ $inputClass }}">
                        </div>
                        <p class="mt-1 text-[10px] text-gray-400">Perkiraan nilai kerugian / risiko finansial; kosongkan bila tidak dapat dikuantifikasi.</p>
                    </div>
                </div>

                {{-- 11. Rekomendasi --}}
                <div class="flex gap-3 dts-step">
                    <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                    <div class="flex-1 min-w-0">
                        <label for="{{ $fid('rekomendasi') }}" class="{{ $stepLabel }}">Rekomendasi <span class="text-red-500">*</span></label>
                        @include('findings.partials.rich-field', ['field' => 'rekomendasi', 'locked' => $kkpLocked, 'placeholder' => $hints['rekomendasi']])
                        @if ($kkpLocked) <p class="mt-1 text-[10px] text-amber-700"><i class="fa-solid fa-lock mr-0.5"></i> {{ $lockNote }}</p> @endif
                    </div>
                </div>

                {{-- 12. Unit / PIC Penanggung Jawab --}}
                <div class="flex gap-3 dts-step">
                    <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                    <div class="flex-1 min-w-0">
                        <label for="{{ $fid('pic') }}" class="{{ $stepLabel }}">Unit / PIC Penanggung Jawab (Auditi) <span class="text-red-500">*</span></label>
                        <input id="{{ $fid('pic') }}" type="text" name="{{ $n('pic') }}" x-model="fields.pic" maxlength="255" placeholder="mis. VP Flight Operations" class="{{ $inputClass }} mt-1">
                    </div>
                </div>

                {{-- 13. Tanggapan Auditee --}}
                <div class="flex gap-3 dts-step">
                    <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                    <div class="flex-1 min-w-0">
                        <label for="{{ $fid('tanggapan_auditee') }}" class="{{ $stepLabel }}">Tanggapan Auditee (Substantif) saat Exit Meeting</label>
                        @include('findings.partials.rich-field', ['field' => 'tanggapan_auditee', 'locked' => false, 'rows' => 5,
                            'placeholder' => 'Diisi setelah exit meeting — tanggapan substantif auditee atas temuan dan rekomendasi.'])
                        @include('findings.partials.attachment-field', ['section' => 'tanggapan_auditee', 'existing' => $attachments->get('tanggapan_auditee'), 'prefix' => $prefix])
                    </div>
                </div>

                {{-- 14. Rencana Tindak Lanjut (Target Waktu ditetapkan di Laporan / LHP) --}}
                <div class="flex gap-3 dts-step">
                    <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                    <div class="flex-1 min-w-0">
                        <label for="{{ $fid('rencana_tindak_lanjut') }}" class="{{ $stepLabel }}">Rencana Tindak Lanjut</label>
                        <p class="text-[11px] text-gray-500">(Kesepakatan Exit Meeting)</p>
                        @include('findings.partials.rich-field', ['field' => 'rencana_tindak_lanjut', 'locked' => false,
                            'placeholder' => 'Rencana tindak lanjut yang disepakati auditee saat exit meeting.'])
                    </div>
                </div>

                {{-- 15. Kesimpulan: Temuan & Rekomendasi (teks bebas) — diambil Matriks Tindak Lanjut di Laporan Audit --}}
                <div class="flex gap-3 dts-step" data-dts-kesimpulan>
                    <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                    <div class="flex-1 min-w-0">
                        <p class="{{ $stepLabel }}">Kesimpulan</p>
                        <p class="text-[11px] text-gray-500">Ringkasan Temuan &amp; Rekomendasi untuk Matriks Tindak Lanjut di Laporan Audit (bukan dari Kondisi).</p>
                        <div class="mt-2 grid grid-cols-1 lg:grid-cols-2 gap-4">
                            <div>
                                <label for="{{ $fid('kesimpulan_temuan') }}" class="block text-xs font-semibold text-gray-700 mb-1">Temuan</label>
                                <textarea id="{{ $fid('kesimpulan_temuan') }}" name="{{ $n('kesimpulan_temuan') }}" rows="5" x-model="fields.kesimpulan_temuan" maxlength="10000"
                                    placeholder="Uraian singkat temuan di bawah judul (mis. poin-poin kondisi)."
                                    class="{{ $sheetInput }}"></textarea>
                            </div>
                            <div>
                                <label for="{{ $fid('kesimpulan_rekomendasi') }}" class="block text-xs font-semibold text-gray-700 mb-1">Rekomendasi</label>
                                <textarea id="{{ $fid('kesimpulan_rekomendasi') }}" name="{{ $n('kesimpulan_rekomendasi') }}" rows="5" x-model="fields.kesimpulan_rekomendasi" maxlength="10000"
                                    placeholder='Satu butir per baris, mis. "1. Agar ...".'
                                    class="{{ $sheetInput }}"></textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endunless
    </div>
</div>
