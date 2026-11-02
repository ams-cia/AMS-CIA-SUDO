{{-- Form Draft BATL (Penyelia SPT). Saat ubah, controller mengirim $batl. --}}
@php
    $editing = $batl !== null;
@endphp
<x-app-layout>
    <x-feature-banner
        badge="FORMULIR BATL"
        :title="$editing ? 'Ubah Berita Acara Tindak Lanjut — '.$batl->nomor_batl : 'Draft Berita Acara Tindak Lanjut (BATL)'"
        icon="fa-solid fa-file-signature"
        description="Susun berita acara hasil pemantauan tindak lanjut rekomendasi audit. Daftar rekomendasi dan statusnya diambil otomatis dari SPT yang dipilih."
    >
        <x-slot name="actions">
            <a href="{{ route('batls.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Daftar BATL
            </a>
        </x-slot>
    </x-feature-banner>

    @if ($errors->any())
        <div class="mb-6 max-w-4xl mx-auto bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-xs">
            <p class="font-bold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Terdapat kesalahan pada form:</p>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden max-w-4xl mx-auto">
        <form action="{{ $editing ? route('batls.update', $batl) : route('batls.store') }}" method="POST" class="p-6 space-y-6">
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label for="spt_id" class="block text-xs font-semibold text-gray-700 mb-1">Surat Perintah Tugas <span class="text-red-500">*</span></label>
                    <select id="spt_id" name="spt_id" class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen text-sm" required>
                        @foreach ($spts as $spt)
                            <option value="{{ $spt->id }}" @selected((int) old('spt_id', $batl?->spt_id) === $spt->id)>{{ $spt->nomor_surat }} - {{ $spt->perihal }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="tanggal_batl" class="block text-xs font-semibold text-gray-700 mb-1">Tanggal BATL <span class="text-red-500">*</span></label>
                    <input id="tanggal_batl" type="date" name="tanggal_batl" value="{{ old('tanggal_batl', $editing ? $batl->tanggal_batl->toDateString() : date('Y-m-d')) }}" class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen text-sm" required>
                </div>
            </div>

            <div>
                <label for="judul_batl" class="block text-xs font-semibold text-gray-700 mb-1">Judul BATL <span class="text-red-500">*</span></label>
                <input id="judul_batl" type="text" name="judul_batl" value="{{ old('judul_batl', $batl?->judul_batl) }}" class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen text-sm" required>
            </div>

            <div>
                <label for="uraian" class="block text-xs font-semibold text-gray-700 mb-1">Uraian Hasil Tindak Lanjut</label>
                <textarea id="uraian" name="uraian" rows="5" class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen text-xs">{{ old('uraian', $batl?->uraian) }}</textarea>
            </div>

            <div>
                <label for="kesimpulan" class="block text-xs font-semibold text-gray-700 mb-1">Kesimpulan</label>
                <textarea id="kesimpulan" name="kesimpulan" rows="4" class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen text-xs">{{ old('kesimpulan', $batl?->kesimpulan) }}</textarea>
            </div>

            <div class="pt-4 border-t border-gray-100 flex items-center justify-end gap-3">
                <a href="{{ route('batls.index') }}" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-lg transition">Batal</a>
                <button type="submit" class="px-5 py-2.5 bg-citilinkDarkGreen hover:bg-[#004a40] text-white text-sm font-semibold rounded-lg shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-floppy-disk"></i> {{ $editing ? 'Simpan Perubahan' : 'Simpan Draft BATL' }}
                </button>
            </div>
        </form>
    </div>
</x-app-layout>
