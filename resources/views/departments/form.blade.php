@use('App\Models\Department')
<x-app-layout form3d>
    @php
        $editing = $department->exists;
        $inputClass = 'w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen';
    @endphp

    <x-feature-banner
        badge="BACKEND · MANAJEMEN GROUP DIVISI"
        icon="fa-solid fa-building"
        :title="$editing ? 'Edit Group Divisi '.$department->code : 'Tambah Group Divisi'"
        description="Group Divisi PT Citilink Indonesia: direktorat, kode organisasi, nama Group Divisi, pejabat (position), dan manual type."
    >
        <x-slot name="actions">
            <a href="{{ route('backend.departments.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </x-slot>
    </x-feature-banner>

    @if ($errors->any())
        <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-xs">
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $editing ? route('backend.departments.update', $department) : route('backend.departments.store') }}"
        class="max-w-3xl bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-5">
        @csrf
        @if ($editing) @method('PUT') @endif

        {{-- Status: diubah lewat Perubahan Struktur agar tercatat bersama No. SK & lineage --}}
        @if ($editing)
            <div class="flex flex-wrap items-center gap-3 rounded-lg border px-4 py-3 text-xs {{ $department->isActive() ? 'border-emerald-200 bg-emerald-50/60' : 'border-gray-200 bg-gray-50' }}">
                <span class="font-semibold text-gray-700">Status:</span>
                <span class="px-2 py-0.5 rounded-full font-bold {{ $department->isActive() ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-200 text-gray-600' }}">{{ Department::STATUSES[$department->status ?? 'ACTIVE'] }}</span>
                @if ($department->active_from || $department->active_until)
                    <span class="text-gray-500">
                        {{ $department->active_from ? 'sejak '.$department->active_from->locale('id')->translatedFormat('d M Y') : '' }}
                        {{ $department->active_until ? 's/d '.$department->active_until->locale('id')->translatedFormat('d M Y') : '' }}
                    </span>
                @endif
                <a href="{{ route('backend.structure-changes.create', ['from' => $department->id, 'type' => $department->isActive() ? 'rename' : 'reactivate']) }}"
                    class="ml-auto font-bold text-violet-700 hover:underline"><i class="fa-solid fa-code-branch mr-1"></i>Perubahan Struktur</a>
            </div>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-[8rem_1fr_10rem] gap-4">
            <div>
                <label for="sort_order" class="block text-xs font-semibold text-gray-700 mb-1">No</label>
                <input id="sort_order" type="number" name="sort_order" min="1" max="998" value="{{ old('sort_order', $department->sort_order < 999 ? $department->sort_order : '') }}" class="{{ $inputClass }}">
            </div>
            <div>
                <label for="code" class="block text-xs font-semibold text-gray-700 mb-1">Code <span class="text-red-500">*</span></label>
                <input id="code" type="text" name="code" value="{{ old('code', $department->code) }}" required maxlength="20" placeholder="mis. JKTDAQG" class="{{ $inputClass }} font-mono uppercase">
                <p class="mt-1 text-[10px] text-gray-400">
                    Kode organisasi Citilink (juga dipakai pada penomoran surat).
                    @if ($editing)
                        Ubah di sini hanya untuk koreksi salah ketik. Ganti kode resmi (SK) lewat <strong>Perubahan Struktur</strong> agar kode lama tetap tersimpan.
                    @endif
                </p>
            </div>
            <div>
                <label for="manual_type" class="block text-xs font-semibold text-gray-700 mb-1">Manual Type <span class="text-red-500">*</span></label>
                <select id="manual_type" name="manual_type" required class="{{ $inputClass }}">
                    @foreach (Department::MANUAL_TYPES as $type)
                        <option value="{{ $type }}" @selected(old('manual_type', $department->manual_type) === $type)>{{ $type }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div>
            <label for="directorate_id" class="block text-xs font-semibold text-gray-700 mb-1">Direktorat</label>
            <select id="directorate_id" name="directorate_id" class="{{ $inputClass }}">
                <option value="">— Belum ditetapkan —</option>
                @foreach ($directorates as $directorate)
                    <option value="{{ $directorate->id }}" @selected((int) old('directorate_id', $department->directorate_id) === $directorate->id)>
                        {{ $directorate->label }}{{ $directorate->isActive() ? '' : ' — Nonaktif' }}
                    </option>
                @endforeach
            </select>
            @if ($editing)
                <p class="mt-1 text-[10px] text-gray-400">Untuk perpindahan direktorat resmi (dengan No. SK), gunakan Perubahan Struktur → Pindah Direktorat.</p>
            @endif
        </div>

        <div>
            <label for="name" class="block text-xs font-semibold text-gray-700 mb-1">Group Divisi <span class="text-red-500">*</span></label>
            <input id="name" type="text" name="name" value="{{ old('name', $department->name) }}" required maxlength="255" placeholder="mis. Internal Audit Group" class="{{ $inputClass }}">
        </div>

        <div>
            <label for="position" class="block text-xs font-semibold text-gray-700 mb-1">Position (Pejabat) <span class="text-red-500">*</span></label>
            <input id="position" type="text" name="position" value="{{ old('position', $department->position) }}" required maxlength="255" placeholder="mis. Internal Audit Group Head" class="{{ $inputClass }}">
            <p class="mt-1 text-[10px] text-gray-400">Dipakai sebagai PIC Group Divisi default pada temuan & rekomendasi.</p>
        </div>

        <div>
            <label for="description" class="block text-xs font-semibold text-gray-700 mb-1">Keterangan</label>
            <textarea id="description" name="description" rows="3" maxlength="2000" class="{{ $inputClass }}">{{ old('description', $department->description) }}</textarea>
        </div>

        {{-- Alasan perubahan: wajib saat mengubah, disimpan bersama nilai sebelum → sesudah di Riwayat Perubahan --}}
        @if ($editing)
            <div class="rounded-lg border border-amber-200 bg-amber-50/60 p-4">
                <label for="catatan" class="block text-xs font-semibold text-gray-700 mb-1">Catatan Perubahan <span class="text-red-500">*</span></label>
                <textarea id="catatan" name="catatan" rows="3" maxlength="1000" required
                    placeholder="mis. Koreksi penulisan nama Group Divisi sesuai struktur organisasi terbaru."
                    class="{{ $inputClass }} @error('catatan') border-red-400 @enderror">{{ old('catatan') }}</textarea>
                <p class="mt-1 text-[10px] text-gray-500">Wajib diisi. Tercatat di Riwayat Perubahan bersama nama pengubah, waktu, dan data sebelum → sesudah.</p>
                @error('catatan') <p class="mt-1 text-[11px] font-semibold text-red-600">{{ $message }}</p> @enderror
            </div>
        @endif

        <div class="flex justify-end gap-3 pt-2 border-t border-gray-100">
            <a href="{{ route('backend.departments.index') }}" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-lg">Batal</a>
            <button class="px-5 py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-lg shadow-md flex items-center gap-2">
                <i class="fa-solid fa-floppy-disk"></i> {{ $editing ? 'Simpan Perubahan' : 'Simpan Group Divisi' }}
            </button>
        </div>
    </form>

    @if ($editing)
        <section class="max-w-3xl mt-6 bg-white rounded-xl border border-gray-200 shadow-sm p-6" aria-labelledby="history-title">
            <h3 id="history-title" class="text-sm font-black text-gray-900 flex items-center gap-2">
                <i class="fa-solid fa-clock-rotate-left text-citilinkDarkGreen"></i> Riwayat Perubahan
                <span class="text-[11px] font-semibold text-gray-400">({{ count($history) }})</span>
            </h3>
            <div class="mt-4">
                @include('departments.partials.history', ['history' => $history])
            </div>
        </section>
    @endif
</x-app-layout>
