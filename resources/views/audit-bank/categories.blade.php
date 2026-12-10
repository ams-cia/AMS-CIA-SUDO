<x-app-layout>
    @php
        $input = 'w-full border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen';
    @endphp

    <x-feature-banner
        badge="AUDIT BANK · PENGATURAN"
        icon="fa-solid fa-sliders"
        title="Kategori Dokumen"
        description="Atur kategori dokumen Audit Bank: kategori wajib/opsional untuk perhitungan kelengkapan, aktif/nonaktif, dan tambah kategori Data Pendukung baru. Nama enam kategori dokumen audit (KKP, DTS, LHP, Exsum, MTL, BATL) tetap."
    >
        <x-slot name="actions">
            <a href="{{ route('audit-bank.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Audit Bank
            </a>
        </x-slot>
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-sm">
            @foreach ($errors->all() as $error)
                <p><i class="fa-solid fa-triangle-exclamation mr-1"></i> {{ $error }}</p>
            @endforeach
        </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="xl:col-span-2 space-y-6">
            @foreach ($groups as $group => $groupLabel)
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-100 bg-gray-50/60">
                        <p class="font-black text-gray-900">{{ $groupLabel }}</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-[13px]">
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($categories->get($group, collect()) as $category)
                                    <tr>
                                        <td colspan="{{ $group === 'audit' ? 6 : 5 }}" class="p-0">
                                            <form method="POST" action="{{ route('audit-bank.categories.update', $category) }}" class="flex flex-wrap items-center gap-3 px-3 py-2.5">
                                                @csrf @method('PUT')
                                                <div class="w-40">
                                                    @if ($category->is_core)
                                                        <p class="font-black text-gray-900">{{ $category->name }}</p>
                                                        <p class="text-[10px] text-gray-400"><i class="fa-solid fa-lock mr-0.5"></i> kategori inti</p>
                                                    @else
                                                        <input type="text" name="name" value="{{ $category->name }}" required maxlength="100" class="{{ $input }} font-semibold" aria-label="Nama kategori">
                                                    @endif
                                                </div>
                                                <input type="text" name="description" value="{{ $category->description }}" maxlength="255" class="{{ $input }} flex-1 min-w-[10rem]" aria-label="Keterangan" placeholder="Keterangan">
                                                @if ($group === 'audit')
                                                    <label class="flex items-center gap-1.5 text-xs text-gray-700">
                                                        <input type="checkbox" name="is_required" value="1" @checked($category->is_required) class="rounded border-gray-300 text-citilinkDarkGreen focus:ring-citilinkGreen"> Wajib
                                                    </label>
                                                @endif
                                                <label class="flex items-center gap-1.5 text-xs text-gray-700">
                                                    <input type="checkbox" name="is_active" value="1" @checked($category->is_active) class="rounded border-gray-300 text-citilinkDarkGreen focus:ring-citilinkGreen"> Aktif
                                                </label>
                                                @unless ($category->isAudit())
                                                    <span class="w-14 text-center text-xs font-bold text-gray-700 tabular-nums" title="Dokumen aktif">{{ $category->documents_count }} dok.</span>
                                                @endunless
                                                <button type="submit" class="px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-citilinkDarkGreen text-xs font-bold rounded-lg">Simpan</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="py-6 text-center text-xs text-gray-400">Belum ada kategori.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 h-fit">
            <p class="font-black text-gray-900 mb-1">Tambah Kategori Data Pendukung</p>
            <p class="text-xs text-gray-500 mb-4">Contoh: Kebijakan, Peraturan, Kontrak. Data Pendukung tidak dihitung pada kelengkapan dokumen. Dokumen audit (KKP, DTS, LHP, Exsum, MTL, BATL) terhubung otomatis dari menunya.</p>
            <form method="POST" action="{{ route('audit-bank.categories.store') }}" class="space-y-3">
                @csrf
                <input type="hidden" name="group" value="supporting">
                <div>
                    <label class="block text-xs font-bold text-gray-700 mb-1" for="cat-name">Nama kategori <span class="text-red-500">*</span></label>
                    <input id="cat-name" type="text" name="name" value="{{ old('name') }}" required maxlength="100" class="{{ $input }}">
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-700 mb-1" for="cat-description">Keterangan</label>
                    <input id="cat-description" type="text" name="description" value="{{ old('description') }}" maxlength="255" class="{{ $input }}">
                </div>
                <button type="submit" class="w-full px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-plus"></i> Tambah Kategori
                </button>
            </form>
        </div>
    </div>
</x-app-layout>
