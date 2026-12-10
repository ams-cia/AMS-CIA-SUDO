@use('App\Models\Directorate')
<x-app-layout form3d>
    @php
        $editing = $directorate->exists;
        $inputClass = 'w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen';
    @endphp

    <x-feature-banner
        badge="BACKEND · MANAJEMEN DIREKTORAT"
        icon="fa-solid fa-sitemap"
        :title="$editing ? 'Edit Direktorat '.$directorate->code : 'Tambah Direktorat'"
        description="Direktorat PT Citilink Indonesia: kode, nama, pejabat, dan status. Group Divisi dipindahkan antar-direktorat lewat Perubahan Struktur."
    >
        <x-slot name="actions">
            <a href="{{ route('backend.directorates.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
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

    <form method="POST" action="{{ $editing ? route('backend.directorates.update', $directorate) : route('backend.directorates.store') }}"
        class="max-w-3xl bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-5">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="grid grid-cols-1 sm:grid-cols-[8rem_10rem_1fr] gap-4">
            <div>
                <label for="sort_order" class="block text-xs font-semibold text-gray-700 mb-1">No</label>
                <input id="sort_order" type="number" name="sort_order" min="1" max="998" value="{{ old('sort_order', $directorate->sort_order < 999 ? $directorate->sort_order : '') }}" class="{{ $inputClass }}">
            </div>
            <div>
                <label for="code" class="block text-xs font-semibold text-gray-700 mb-1">Kode Direktorat <span class="text-red-500">*</span></label>
                <input id="code" type="text" name="code" value="{{ old('code', $directorate->code) }}" required maxlength="20" placeholder="mis. DZ" class="{{ $inputClass }} font-mono uppercase">
            </div>
            <div>
                <label for="status" class="block text-xs font-semibold text-gray-700 mb-1">Status <span class="text-red-500">*</span></label>
                <select id="status" name="status" class="{{ $inputClass }}">
                    @foreach (Directorate::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $directorate->status) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div>
            <label for="name" class="block text-xs font-semibold text-gray-700 mb-1">Nama Direktorat <span class="text-red-500">*</span></label>
            <input id="name" type="text" name="name" value="{{ old('name', $directorate->name) }}" required maxlength="255" placeholder="mis. Direktur Utama" class="{{ $inputClass }}">
        </div>

        <div>
            <label for="position" class="block text-xs font-semibold text-gray-700 mb-1">Pejabat</label>
            <input id="position" type="text" name="position" value="{{ old('position', $directorate->position) }}" maxlength="255" placeholder="mis. President & CEO" class="{{ $inputClass }}">
        </div>

        <div>
            <label for="description" class="block text-xs font-semibold text-gray-700 mb-1">Keterangan</label>
            <textarea id="description" name="description" rows="3" maxlength="2000" class="{{ $inputClass }}">{{ old('description', $directorate->description) }}</textarea>
        </div>

        @if ($editing)
            <div class="rounded-lg border border-amber-200 bg-amber-50/60 p-4">
                <label for="catatan" class="block text-xs font-semibold text-gray-700 mb-1">Catatan Perubahan <span class="text-red-500">*</span></label>
                <textarea id="catatan" name="catatan" rows="3" maxlength="1000" required
                    placeholder="mis. Penyesuaian nama direktorat sesuai SK Direksi No. ..."
                    class="{{ $inputClass }} @error('catatan') border-red-400 @enderror">{{ old('catatan') }}</textarea>
                <p class="mt-1 text-[10px] text-gray-500">Wajib diisi. Tercatat di Riwayat Perubahan bersama nama pengubah, waktu, dan data sebelum → sesudah.</p>
                @error('catatan') <p class="mt-1 text-[11px] font-semibold text-red-600">{{ $message }}</p> @enderror
            </div>
        @endif

        <div class="flex justify-end gap-3 pt-2 border-t border-gray-100">
            <a href="{{ route('backend.directorates.index') }}" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-lg">Batal</a>
            <button class="px-5 py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-lg shadow-md flex items-center gap-2">
                <i class="fa-solid fa-floppy-disk"></i> {{ $editing ? 'Simpan Perubahan' : 'Simpan Direktorat' }}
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
