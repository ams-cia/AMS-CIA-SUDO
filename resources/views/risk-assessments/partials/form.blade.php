{{-- Form Risk Assessment (tambah & ubah). Variabel: $risk, $nextCode, $departments, $levels, $action, $method. --}}
@use('App\Models\RiskAssessment')
@use('App\Support\Risk\RiskPalette')
@php
    $inputClass = 'w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen';
    $labelClass = 'block text-xs font-semibold text-gray-700 mb-1';
    $sectionClass = 'bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4';
    $headingClass = 'text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2';
    $required = '<span class="text-red-500">*</span>';
@endphp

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

<form method="POST" action="{{ $action }}"
    x-data="riskForm(@js([
        'likelihood' => (int) old('likelihood', $risk->likelihood ?? 0),
        'impact' => (int) old('impact', $risk->impact ?? 0),
        'levels' => $levels,
        'palette' => RiskPalette::levels(),
    ]))"
    class="grid grid-cols-1 xl:grid-cols-[1fr_22rem] gap-6 items-start">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="space-y-6">
        <!-- A. Identitas Risiko -->
        <div class="{{ $sectionClass }}">
            <h3 class="{{ $headingClass }}"><i class="fa-solid fa-id-card mr-2"></i> A. Identitas Risiko</h3>

            <div class="grid grid-cols-1 sm:grid-cols-[9rem_9rem_1fr] gap-4">
                <div>
                    <label class="{{ $labelClass }}">Risk ID</label>
                    <input type="text" value="{{ $nextCode }}" readonly tabindex="-1"
                        class="w-full border-gray-200 bg-gray-50 rounded-lg text-sm font-mono font-bold text-citilinkDarkGreen cursor-not-allowed focus:ring-0 focus:border-gray-200">
                </div>
                <div>
                    <label for="year" class="{{ $labelClass }}">Tahun/Periode {!! $required !!}</label>
                    <input id="year" type="number" name="year" min="2000" max="2100" required value="{{ old('year', $risk->year) }}" class="{{ $inputClass }}">
                </div>
                <div>
                    <label for="department_id" class="{{ $labelClass }}">Group Divisi {!! $required !!}</label>
                    <select id="department_id" name="department_id" required class="{{ $inputClass }}">
                        <option value="">-- Pilih Group Divisi --</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected((int) old('department_id', $risk->department_id) === $department->id)>{{ $department->option_label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="unit_name" class="{{ $labelClass }}">Unit/Departemen</label>
                    <input id="unit_name" type="text" name="unit_name" maxlength="255" value="{{ old('unit_name', $risk->unit_name) }}" class="{{ $inputClass }}">
                </div>
                <div>
                    <label for="risk_owner" class="{{ $labelClass }}">Pemilik Risiko/Risk Owner</label>
                    <input id="risk_owner" type="text" name="risk_owner" maxlength="255" value="{{ old('risk_owner', $risk->risk_owner) }}" class="{{ $inputClass }}">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-[1fr_14rem] gap-4">
                <div>
                    <label for="process" class="{{ $labelClass }}">Aktivitas/Proses {!! $required !!}</label>
                    <input id="process" type="text" name="process" required maxlength="255" value="{{ old('process', $risk->process) }}"
                        placeholder="mis. Pengelolaan hak akses aplikasi" class="{{ $inputClass }}">
                </div>
                <div>
                    <label for="category" class="{{ $labelClass }}">Jenis Risiko</label>
                    <select id="category" name="category" class="{{ $inputClass }}">
                        <option value="">-- Pilih Jenis --</option>
                        @foreach (RiskAssessment::CATEGORIES as $category)
                            <option value="{{ $category }}" @selected(old('category', $risk->category) === $category)>{{ $category }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <!-- B. Identifikasi Risiko -->
        <div class="{{ $sectionClass }}">
            <h3 class="{{ $headingClass }}"><i class="fa-solid fa-circle-exclamation mr-2"></i> B. Identifikasi Risiko</h3>

            <div>
                <label for="title" class="{{ $labelClass }}">Risk Event/Risiko {!! $required !!}</label>
                <input id="title" type="text" name="title" required maxlength="255" value="{{ old('title', $risk->title) }}"
                    placeholder="mis. Akses tidak sah ke sistem keuangan" class="{{ $inputClass }}">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="cause" class="{{ $labelClass }}">Penyebab Risiko</label>
                    <textarea id="cause" name="cause" rows="3" maxlength="5000" class="{{ $inputClass }} leading-relaxed">{{ old('cause', $risk->cause) }}</textarea>
                </div>
                <div>
                    <label for="impact_description" class="{{ $labelClass }}">Dampak Risiko</label>
                    <textarea id="impact_description" name="impact_description" rows="3" maxlength="5000" class="{{ $inputClass }} leading-relaxed">{{ old('impact_description', $risk->impact_description) }}</textarea>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-[1fr_16rem] gap-4">
                <div>
                    <label for="control_description" class="{{ $labelClass }}">Existing Control/Pengendalian yang sudah ada</label>
                    <textarea id="control_description" name="control_description" rows="3" maxlength="2000" class="{{ $inputClass }} leading-relaxed">{{ old('control_description', $risk->control_description) }}</textarea>
                </div>
                <div>
                    <label for="control_effectiveness" class="{{ $labelClass }}">Efektivitas Control</label>
                    <select id="control_effectiveness" name="control_effectiveness" class="{{ $inputClass }}">
                        @foreach (RiskAssessment::CONTROL_EFFECTIVENESS as $option => $hint)
                            <option value="{{ $option }}" title="{{ $hint }}" @selected(old('control_effectiveness', $risk->control_effectiveness ?? 'Not Assessed') === $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label for="description" class="{{ $labelClass }}">Keterangan Tambahan</label>
                <textarea id="description" name="description" rows="2" maxlength="5000" class="{{ $inputClass }} leading-relaxed">{{ old('description', $risk->description) }}</textarea>
            </div>
        </div>

        <!-- C. Penilaian Risiko -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-5">
            <h3 class="{{ $headingClass }}"><i class="fa-solid fa-scale-balanced mr-2"></i> C. Penilaian Risiko</h3>

            @foreach (['likelihood' => ['Likelihood', RiskAssessment::LIKELIHOOD], 'impact' => ['Impact', RiskAssessment::IMPACT]] as $field => [$label, $scale])
                <fieldset>
                    <legend class="text-xs font-semibold text-gray-700 mb-2">{{ $label }} {!! $required !!}</legend>
                    <div class="grid grid-cols-1 sm:grid-cols-5 gap-2">
                        @foreach ($scale as $value => $meta)
                            <label class="cursor-pointer rounded-lg border p-2.5 transition hover:border-citilinkGreen"
                                :class="{{ $field }} === {{ $value }} ? 'border-citilinkDarkGreen bg-emerald-50 ring-1 ring-citilinkDarkGreen' : 'border-gray-200'">
                                <input type="radio" name="{{ $field }}" value="{{ $value }}" x-model.number="{{ $field }}" required class="sr-only">
                                <span class="flex items-baseline gap-1.5">
                                    <span class="text-lg font-black text-gray-900">{{ $value }}</span>
                                    <span class="text-xs font-bold text-gray-700">{{ $meta['label'] }}</span>
                                </span>
                                <span class="block mt-1 text-[10px] leading-snug text-gray-500">{{ $meta['description'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach

            <p class="text-xs text-gray-500"><i class="fa-solid fa-circle-info mr-1"></i> Risk Score dan Risk Level dihitung otomatis oleh sistem (Likelihood × Impact).</p>
        </div>

        <!-- D. Mitigasi -->
        <div class="{{ $sectionClass }}">
            <h3 class="{{ $headingClass }}"><i class="fa-solid fa-shield-heart mr-2"></i> D. Mitigasi</h3>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="mitigation" class="{{ $labelClass }}">Rencana Mitigasi</label>
                    <textarea id="mitigation" name="mitigation" rows="3" maxlength="5000" class="{{ $inputClass }} leading-relaxed">{{ old('mitigation', $risk->mitigation) }}</textarea>
                </div>
                <div>
                    <label for="action_plan" class="{{ $labelClass }}">Action Plan</label>
                    <textarea id="action_plan" name="action_plan" rows="3" maxlength="5000" class="{{ $inputClass }} leading-relaxed">{{ old('action_plan', $risk->action_plan) }}</textarea>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="pic" class="{{ $labelClass }}">PIC</label>
                    <input id="pic" type="text" name="pic" maxlength="255" value="{{ old('pic', $risk->pic) }}" class="{{ $inputClass }}">
                </div>
                <div>
                    <label for="target_date" class="{{ $labelClass }}">Target Penyelesaian</label>
                    <input id="target_date" type="date" name="target_date" value="{{ old('target_date', $risk->target_date?->format('Y-m-d')) }}" class="{{ $inputClass }}">
                </div>
                <div>
                    <label for="status" class="{{ $labelClass }}">Status Mitigasi {!! $required !!}</label>
                    <select id="status" name="status" required class="{{ $inputClass }}">
                        @foreach (RiskAssessment::STATUSES as $status)
                            <option value="{{ $status }}" @selected(old('status', $risk->status ?? RiskAssessment::STATUSES[0]) === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label for="notes" class="{{ $labelClass }}">Catatan</label>
                <textarea id="notes" name="notes" rows="2" maxlength="5000" class="{{ $inputClass }} leading-relaxed">{{ old('notes', $risk->notes) }}</textarea>
            </div>
        </div>
    </div>

    <!-- Pratinjau skor -->
    <aside class="xl:sticky xl:top-0 space-y-4">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <h3 class="text-sm font-black text-gray-900 mb-4">Risk Score</h3>
            <div class="flex items-center gap-4">
                <span class="w-16 h-16 rounded-full border-2 flex items-center justify-center text-2xl font-black"
                    :class="level ? palette[level].circle : 'bg-gray-50 border-gray-200 text-gray-300'" x-text="score || '–'"></span>
                <div>
                    <p class="text-xs text-gray-500" x-text="score ? likelihood + ' × ' + impact + ' = ' + score : 'Pilih Likelihood & Impact'"></p>
                    <template x-if="level">
                        <span class="mt-1 inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md border text-xs font-bold" :class="palette[level].badge">
                            <span class="w-1.5 h-1.5 rounded-full" :class="palette[level].dot"></span><span x-text="level + ' Risk'"></span>
                        </span>
                    </template>
                </div>
            </div>

            <div class="mt-5 grid grid-cols-5 gap-1">
                @foreach (array_reverse(RiskAssessment::LIKELIHOOD, true) as $l => $likelihood)
                    @foreach (RiskAssessment::IMPACT as $i => $impact)
                        <span class="h-8 rounded border text-[10px] font-bold flex items-center justify-center {{ RiskPalette::level(RiskAssessment::levelForScore($l * $i))['cell'] }}"
                            :class="likelihood === {{ $l }} && impact === {{ $i }} ? 'ring-2 ring-offset-1 ring-citilinkDarkGreen scale-110' : 'opacity-60'">{{ $l * $i }}</span>
                    @endforeach
                @endforeach
            </div>
            <p class="mt-2 text-[10px] text-gray-400">Baris = Likelihood (5 → 1), kolom = Impact (1 → 5).</p>
        </div>

        <button type="submit" class="w-full py-3 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-xl shadow-md flex items-center justify-center gap-2">
            <i class="fa-solid fa-floppy-disk"></i> {{ $risk->exists ? 'Simpan Perubahan' : 'Simpan Risk Assessment' }}
        </button>
        <a href="{{ $risk->exists ? route('risk-assessments.show', $risk) : route('risk-assessments.index') }}" class="block text-center text-xs font-semibold text-gray-500 hover:text-gray-700">Batal</a>
    </aside>
</form>

<script>
    window.riskForm = function (config) {
        return {
            likelihood: config.likelihood,
            impact: config.impact,
            palette: config.palette,

            get score() {
                return this.likelihood && this.impact ? this.likelihood * this.impact : 0;
            },

            get level() {
                if (!this.score) return null;
                return Object.keys(config.levels).find(level =>
                    this.score >= config.levels[level].min && this.score <= config.levels[level].max) || null;
            },
        };
    };
</script>
