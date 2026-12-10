@use('App\Models\AuditPlan')
<x-app-layout form3d>
    <x-slot name="header">Create Annual Audit</x-slot>

    @php
        $inputClass = 'w-full border-gray-300 rounded-lg shadow-2xs focus:border-citilinkGreen focus:ring-1 focus:ring-citilinkGreen text-xs py-2.5';
        $labelClass = 'block text-xs font-bold text-gray-700 mb-1.5';
    @endphp

    <x-feature-banner
        badge="FORMULIR RENCANA AUDIT"
        title="Create New Annual Audit"
        icon="fa-regular fa-calendar-plus"
        description="Isi program kerja audit, tipe, Group Divisi, dan prioritas untuk menambahkan rencana audit baru ke dalam Program Kerja Pemeriksaan Tahunan (PKPT). Jadwal dan tim audit ditetapkan saat SPT dibuat."
    >
        <x-slot name="actions">
            <a href="{{ route('audit-plans.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Annual Audit
            </a>
        </x-slot>
    </x-feature-banner>

    <div class="bg-white rounded-xl shadow-xs border border-gray-200 overflow-hidden max-w-4xl mx-auto">
        <div class="border-b border-gray-100 bg-gray-50/80 px-6 py-4 flex items-center gap-3">
            <div class="w-8 h-8 rounded-lg bg-citilinkGreen/20 text-citilinkDarkGreen flex items-center justify-center font-bold text-sm">
                <i class="fa-regular fa-calendar-plus"></i>
            </div>
            <div>
                <h3 class="font-extrabold text-gray-800 text-sm">Detail Rencana Penugasan Audit</h3>
                <p class="text-[10px] text-gray-500 uppercase tracking-widest font-semibold">Standar Perencanaan Audit Tahunan</p>
            </div>
        </div>

        @if ($errors->any())
            <div class="mx-6 mt-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-xs">
                <p class="font-bold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Terdapat kesalahan pada form:</p>
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('audit-plans.store') }}" method="POST" class="p-6 space-y-6">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label for="title" class="{{ $labelClass }}">Program Kerja Audit (Judul Audit) <span class="text-red-500">*</span></label>
                    <input id="title" type="text" name="title" value="{{ old('title') }}" maxlength="255" placeholder="mis. Flight Operations Safety & Compliance Audit" class="{{ $inputClass }}" required>
                </div>

                <div>
                    <label for="fiscal_year" class="{{ $labelClass }}">Tahun <span class="text-red-500">*</span></label>
                    <select id="fiscal_year" name="fiscal_year" class="{{ $inputClass }}" required>
                        @foreach (AuditPlan::yearOptions() as $year)
                            <option value="{{ $year }}" @selected((int) old('fiscal_year', date('Y')) === $year)>{{ $year }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-[10px] text-gray-400">Tahun program audit; menentukan Audit ID (mis. {{ AuditPlan::CODE_PREFIX }}-{{ date('Y') }}-001).</p>
                </div>

                <div>
                    <label for="type" class="{{ $labelClass }}">Tipe Audit <span class="text-red-500">*</span></label>
                    <select id="type" name="type" class="{{ $inputClass }}" required>
                        @foreach (AuditPlan::TYPES as $type => $meta)
                            <option value="{{ $type }}" @selected(old('type', 'PKPT') === $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-[10px] text-gray-400">Menentukan form SPT saat membuat draft SPT dari Annual Audit ini.</p>
                </div>

                <div>
                    <label for="division_id" class="{{ $labelClass }}">Group Divisi <span class="text-red-500">*</span></label>
                    <select id="division_id" name="division_id" class="{{ $inputClass }}" required>
                        <option value="">Pilih Group Divisi</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected((int) old('division_id') === $division->id)>{{ $division->label }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="risk_level" class="{{ $labelClass }}">Prioritas <span class="text-red-500">*</span></label>
                    <select id="risk_level" name="risk_level" class="{{ $inputClass }}" required>
                        @foreach (AuditPlan::PRIORITIES as $value => $label)
                            <option value="{{ $value }}" @selected(old('risk_level', 'HIGH') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="status" class="{{ $labelClass }}">Status Perencanaan <span class="text-red-500">*</span></label>
                    <select id="status" name="status" class="{{ $inputClass }}" required>
                        @foreach (AuditPlan::STATUSES as $status)
                            <option value="{{ $status }}" @selected(old('status', 'Planned') === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Penanggungjawab dari daftar Penanggungjawab; ia yang kemudian menetapkan Penyelia lewat Edit Plan --}}
                <div>
                    <label for="penanggungjawab_id" class="{{ $labelClass }}">Penanggungjawab <span class="text-red-500">*</span></label>
                    <select id="penanggungjawab_id" name="penanggungjawab_id" class="{{ $inputClass }}" required>
                        <option value="">Pilih Penanggungjawab</option>
                        @foreach ($penanggungjawabOptions as $option)
                            <option value="{{ $option->id }}" @selected((int) old('penanggungjawab_id', $defaultPenanggungjawabId) === $option->id)>{{ $option->formatted_name }}</option>
                        @endforeach
                    </select>
                    @if ($penanggungjawabOptions->isEmpty())
                        <p class="mt-1 text-[10px] text-red-600">Belum ada akun di daftar Penanggungjawab. Administrator dapat menambahkannya di menu Penanggungjawab.</p>
                    @else
                        <p class="mt-1 text-[10px] text-gray-400">Penanggungjawab Annual Audit ini yang kemudian menetapkan Penyelia.</p>
                    @endif
                </div>

            </div>

            <div>
                <label for="remarks" class="{{ $labelClass }}">Catatan</label>
                <textarea id="remarks" name="remarks" rows="2" maxlength="5000" class="w-full border-gray-300 rounded-lg shadow-2xs focus:border-citilinkGreen focus:ring-1 focus:ring-citilinkGreen text-xs p-3">{{ old('remarks') }}</textarea>
            </div>

            <div class="pt-4 border-t border-gray-100 flex items-center justify-end gap-3">
                <a href="{{ route('audit-plans.index') }}" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold rounded-lg transition">Cancel</a>
                <button type="submit" class="px-5 py-2.5 bg-citilinkDarkGreen hover:bg-[#004a40] text-white text-xs font-bold rounded-lg shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-save"></i> Save Annual Audit
                </button>
            </div>
        </form>
    </div>
</x-app-layout>
