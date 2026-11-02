@use('App\Models\AuditEngagement')
{{-- Form tambah & ubah Audit Engagement. Saat ubah, controller mengirim $engagement (Administrator). --}}
<x-app-layout>
    @php
        $engagement ??= null;
        $editing = $engagement !== null;
        $inputClass = 'w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen';
        $planData = $plans->mapWithKeys(fn ($plan) => [$plan->id => [
            'title' => $plan->title,
            'department_id' => $plan->division_id,
            'auditor_id' => $plan->auditor_id,
            'start' => $plan->start_date?->toDateString(),
            'end' => $plan->end_date?->toDateString(),
            'scope' => $plan->scope_description,
            'spts' => $spts->where('audit_plan_id', $plan->id)->pluck('id')->values(),
        ]]);
        $sptTeams = $spts->mapWithKeys(fn ($spt) => [$spt->id => ['ketua_id' => $spt->ketua_tim_id, 'team' => $spt->auditTeam()]]);
        $auditorList = $auditors->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'code' => $a->employee_code, 'roles' => [\Illuminate\Support\Str::limit($a->job_title, 40)]])->values();
        $config = [
            'plans' => $planData,
            'planId' => (string) old('audit_plan_id', $editing ? $engagement->audit_plan_id : ($selectedPlan?->id ?? '')),
            'sptId' => (string) old('spt_id', $editing ? $engagement->spt_id : ($selectedPlan ? ($spts->firstWhere('audit_plan_id', $selectedPlan->id)?->id ?? '') : '')),
            'title' => old('title', $editing ? $engagement->title : ($selectedPlan?->title ?? '')),
            'departmentId' => (string) old('department_id', $editing ? $engagement->department_id : ($selectedPlan?->department_id ?? '')),
            'leadId' => (string) old('lead_auditor_id', $editing ? $engagement->lead_auditor_id : ($selectedPlan?->auditor_id ?? '')),
            'objective' => old('objective', $editing ? $engagement->objective : ($selectedPlan?->scope_description ?? '')),
            'sptTeams' => $sptTeams,
            'auditorList' => $auditorList,
            'period' => [
                'url' => route('workdays.end-date'),
                'countUrl' => route('workdays.count'),
                'days' => \App\Http\Controllers\AuditEngagementController::DURATION_WORK_DAYS,
                'start' => old('start_date', $defaultStart->toDateString()),
                'end' => old('end_date', $defaultEnd?->toDateString()),
                'error' => $calendarWarning,
            ],
        ];
    @endphp

    <x-feature-banner
        badge="AUDIT LIFECYCLE"
        icon="fa-solid fa-handshake"
        :title="$editing ? 'Edit Audit Engagement — '.$engagement->engagement_code : 'New Audit Engagement'"
        description="Buat engagement dari Annual Audit untuk memantau siklus audit. Group Divisi, lead auditor, dan periode otomatis mengikuti Annual Audit yang dipilih."
    >
        <x-slot name="actions">
            <a href="{{ $editing ? route('audit-engagements.show', $engagement) : route('audit-engagements.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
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

    <form method="POST" action="{{ $editing ? route('audit-engagements.update', $engagement) : route('audit-engagements.store') }}" x-data="engagementForm(@js($config))"
        class="grid grid-cols-1 xl:grid-cols-[1fr_22rem] gap-6 items-start">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="space-y-6">
            <!-- Sumber: Annual Audit & SPT -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-link mr-2"></i> Sumber Penugasan</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="audit_plan_id" class="block text-xs font-semibold text-gray-700 mb-1">Annual Audit</label>
                        <select id="audit_plan_id" name="audit_plan_id" x-model="planId" @change="applyPlan()" class="{{ $inputClass }}">
                            <option value="">-- Tanpa Annual Audit --</option>
                            @foreach ($plans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->nomor_pkpt }} — {{ $plan->title }} ({{ $plan->typeLabel() }})</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-[10px] text-gray-400">Memilih Annual Audit mengisi judul, Group Divisi, lead auditor, tanggal mulai, dan ruang lingkup.</p>
                    </div>
                    <div>
                        <label for="spt_id" class="block text-xs font-semibold text-gray-700 mb-1">Surat Perintah Tugas (SPT)</label>
                        <select id="spt_id" name="spt_id" x-model="sptId" @change="applySpt()" class="{{ $inputClass }}">
                            <option value="">-- Belum ada SPT --</option>
                            @foreach ($spts as $spt)
                                <option value="{{ $spt->id }}">{{ $spt->nomor_surat }} — {{ \Illuminate\Support\Str::limit($spt->perihal, 50) }} ({{ $spt->status }})</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-[10px] text-gray-400">SPT menghubungkan engagement dengan Audit Program, Temuan, dan LHP.</p>
                    </div>
                </div>
            </div>

            <!-- Detail engagement -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-handshake mr-2"></i> Detail Engagement</h3>

                <div>
                    <label for="title" class="block text-xs font-semibold text-gray-700 mb-1">Judul Engagement <span class="text-red-500">*</span></label>
                    <input id="title" type="text" name="title" x-model="title" required maxlength="255" placeholder="mis. Flight Operations Safety Compliance" class="{{ $inputClass }}">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="department_id" class="block text-xs font-semibold text-gray-700 mb-1">Group Divisi <span class="text-red-500">*</span></label>
                        <select id="department_id" name="department_id" x-model="departmentId" required class="{{ $inputClass }}">
                            <option value="">-- Pilih Group Divisi --</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department->id }}">{{ $department->option_label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="lead_auditor_id" class="block text-xs font-semibold text-gray-700 mb-1">Lead Auditor <span class="text-red-500">*</span></label>
                        <select id="lead_auditor_id" name="lead_auditor_id" x-model="leadId" required class="{{ $inputClass }}">
                            <option value="">-- Pilih Lead Auditor --</option>
                            <template x-for="member in leadOptions" :key="member.id">
                                    <option :value="String(member.id)" x-text="member.name + (member.code ? ' (' + member.code + ')' : '') + ' — ' + member.roles.join(' · ')" :selected="String(member.id) === leadId"></option>
                                </template>
                        </select>
                        <p class="mt-1 text-[10px] text-gray-400" x-text="sptTeams[sptId] ? 'Dipilih dari tim SPT: Penyelia, Ketua Tim, Anggota Tim (default Ketua Tim).' : 'Pilih SPT agar Lead Auditor mengikuti tim SPT.'"></p>
                    </div>
                </div>

                <div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="start_date" class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Mulai <span class="text-red-500">*</span></label>
                            <input id="start_date" type="date" name="start_date" x-model="start" @change="recalculate()" required class="{{ $inputClass }}">
                        </div>
                        <div>
                            <label for="end_date" class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Selesai <span class="font-normal text-gray-400">(otomatis · dapat diubah)</span></label>
                            <input id="end_date" type="date" name="end_date" x-model="end" @change="endChanged()" :min="start" required
                                title="Otomatis {{ \App\Http\Controllers\AuditEngagementController::DURATION_WORK_DAYS }} hari kerja dari tanggal mulai — dapat diubah bila audit di luar {{ \App\Http\Controllers\AuditEngagementController::DURATION_WORK_DAYS }} hari kerja"
                                class="w-full rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen"
                                :class="manual ? 'border-sky-300 bg-sky-50/50' : 'border-gray-300'">
                        </div>
                    </div>
                    @include('partials.work-period-summary', ['days' => \App\Http\Controllers\AuditEngagementController::DURATION_WORK_DAYS])
                </div>

                <div>
                    <label for="objective" class="block text-xs font-semibold text-gray-700 mb-1">Tujuan & Ruang Lingkup</label>
                    <textarea id="objective" name="objective" x-model="objective" rows="4" maxlength="5000" class="{{ $inputClass }} leading-relaxed"
                        placeholder="Tujuan pemeriksaan, area yang diaudit, dan periode data yang diuji."></textarea>
                </div>

                <div>
                    <label for="notes" class="block text-xs font-semibold text-gray-700 mb-1">Catatan</label>
                    <textarea id="notes" name="notes" rows="2" maxlength="5000" class="{{ $inputClass }} leading-relaxed">{{ old('notes', $engagement?->notes) }}</textarea>
                </div>
            </div>
        </div>

        <!-- Tahap awal -->
        <aside class="xl:sticky xl:top-0 space-y-4">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <p class="text-xs text-gray-500">Kode Engagement</p>
                <p class="font-mono font-black text-lg text-citilinkDarkGreen">{{ $editing ? $engagement->engagement_code : $nextCode }}</p>
                <p class="text-[10px] text-gray-400">{{ $editing ? 'Kode engagement tidak berubah' : 'Dibuat otomatis berdasarkan tahun mulai' }}</p>

                <p class="mt-5 text-xs font-semibold text-gray-700 mb-2">{{ $editing ? 'Tahap Saat Ini' : 'Tahap Awal' }} <span class="text-red-500">*</span></p>
                <div class="space-y-1.5 max-h-[22rem] overflow-y-auto pr-1">
                    {{-- Alur 1–7: SPT → AP → KKP → DTS → LHA → EXSUM → MTL (Closed hanya untuk engagement yang sudah ditutup) --}}
                    @php
                        $stageChoices = AuditEngagement::STAGES;
                        if ($editing && $engagement->current_stage === AuditEngagement::CLOSED) {
                            $stageChoices[AuditEngagement::CLOSED] = AuditEngagement::stageMeta(AuditEngagement::CLOSED);
                        }
                    @endphp
                    @foreach ($stageChoices as $stage => $meta)
                        <label class="flex items-start gap-2.5 rounded-lg border p-2.5 cursor-pointer transition"
                            :class="stage === '{{ $stage }}' ? 'border-citilinkDarkGreen bg-emerald-50' : 'border-gray-200 hover:border-citilinkGreen'">
                            <input type="radio" name="current_stage" value="{{ $stage }}" x-model="stage" class="mt-0.5 text-citilinkDarkGreen focus:ring-citilinkGreen">
                            <span>
                                <span class="block text-xs font-bold text-gray-900">{{ $stage === AuditEngagement::CLOSED ? 'Closed' : $loop->iteration.'. '.$meta['label'].' ('.$meta['code'].')' }}</span>
                                <span class="block text-[10px] text-gray-500 leading-snug">{{ $meta['description'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <button type="submit" class="w-full py-3 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-xl shadow-md flex items-center justify-center gap-2">
                <i class="fa-solid fa-floppy-disk"></i> {{ $editing ? 'Simpan Perubahan' : 'Simpan Engagement' }}
            </button>
            <a href="{{ $editing ? route('audit-engagements.show', $engagement) : route('audit-engagements.index') }}" class="block text-center text-xs font-semibold text-gray-500 hover:text-gray-700">Batal</a>
        </aside>
    </form>

    @include('partials.work-period-script')
    <script>
        window.engagementForm = function (config) {
            // Periode (tanggal mulai → selesai 90 hari kerja) memakai komponen bersama workPeriod
            return Object.assign(window.workPeriod(config.period), {
                plans: config.plans,
                planId: config.planId,
                sptId: config.sptId,
                title: config.title,
                departmentId: config.departmentId,
                leadId: config.leadId,
                objective: config.objective,
                stage: @js(old('current_stage', $engagement?->current_stage ?? array_key_first(AuditEngagement::STAGES))),
                sptTeams: config.sptTeams,
                auditorList: config.auditorList,

                // Lead Auditor: tim SPT bila SPT dipilih, selain itu seluruh auditor
                get leadOptions() {
                    return this.sptTeams[this.sptId] ? this.sptTeams[this.sptId].team : this.auditorList;
                },

                applySpt() {
                    const spt = this.sptTeams[this.sptId];
                    if (!spt) return;
                    if (!spt.team.some(m => String(m.id) === this.leadId)) {
                        this.leadId = spt.ketua_id ? String(spt.ketua_id) : (spt.team[0] ? String(spt.team[0].id) : '');
                    }
                },

                applyPlan() {
                    const plan = this.plans[this.planId];
                    if (!plan) return;

                    this.title = plan.title || this.title;
                    this.departmentId = plan.department_id ? String(plan.department_id) : this.departmentId;
                    this.leadId = plan.auditor_id ? String(plan.auditor_id) : this.leadId;
                    this.objective = plan.scope || this.objective;
                    if (plan.spts.length) {
                        this.sptId = String(plan.spts[0]);
                        this.applySpt();
                    }
                    if (plan.start) {
                        this.start = plan.start;
                        // Ikuti rencana selesai Annual Audit bila berbeda dari 90 hari kerja (diubah manual)
                        this.recalculate().then(() => {
                            if (plan.end && plan.end !== this.end) {
                                this.end = plan.end;
                                this.endChanged();
                            }
                        });
                    }
                },
            });
        };
    </script>
</x-app-layout>
