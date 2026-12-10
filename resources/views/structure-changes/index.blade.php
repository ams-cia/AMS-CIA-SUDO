<x-app-layout>
    <x-feature-banner
        badge="BACKEND · PERUBAHAN STRUKTUR"
        icon="fa-solid fa-code-branch"
        title="Riwayat Perubahan Struktur"
        description="Seluruh ganti kode, pemekaran, peleburan / penyatuan, pindah direktorat, penonaktifan, dan pengaktifan kembali Group Divisi — dengan No. SK, tanggal efektif, catatan, dan pencatatnya."
    >
        <x-slot name="actions">
            @include('backend.partials.export-button', ['dataset' => 'structure-changes'])
            <a href="{{ route('backend.departments.index') }}" class="px-4 py-2.5 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-2 border border-white/20">
                <i class="fa-solid fa-building"></i> Group Divisi
            </a>
            <a href="{{ route('backend.structure-changes.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                <i class="fa-solid fa-plus"></i> Catat Perubahan Struktur
            </a>
        </x-slot>
    </x-feature-banner>

    @if (session('success'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('success') }}
        </div>
    @endif

    <div x-data="{ rows: @js($rows), pager: amsPager() }" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-[13px]">
                <thead class="bg-gray-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                    <tr>
                        <th class="py-3 px-3 whitespace-nowrap">Tanggal Efektif</th>
                        <th class="py-3 px-3">Jenis</th>
                        <th class="py-3 px-3">Asal</th>
                        <th class="py-3 px-3">Tujuan</th>
                        <th class="py-3 px-3">No. SK &amp; Catatan</th>
                        <th class="py-3 px-3 whitespace-nowrap">Dicatat oleh</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 align-top">
                    <template x-for="row in pager.slice(rows)" :key="row.id">
                        <tr class="hover:bg-gray-50/80">
                            <td class="py-3 px-3 whitespace-nowrap font-semibold text-gray-800" x-text="row.effective_date"></td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                <span class="inline-flex px-2 py-0.5 rounded-full bg-violet-50 text-violet-700 text-[11px] font-bold" x-text="row.type_label"></span>
                            </td>
                            <td class="py-3 px-3">
                                <template x-for="item in row.from" :key="item.code">
                                    <p class="text-xs"><span class="font-mono font-bold" x-text="item.code"></span> <span class="text-gray-500" x-text="item.name"></span></p>
                                </template>
                                <template x-if="row.type === 'move' && row.from.length">
                                    <p class="text-[11px] text-violet-700 mt-0.5" x-text="(row.from[0].before_directorate || 'Belum ditetapkan') + ' → ' + (row.from[0].after_directorate || '-')"></p>
                                </template>
                                <span x-show="!row.from.length" class="text-gray-400">—</span>
                            </td>
                            <td class="py-3 px-3">
                                <template x-for="item in row.to" :key="item.code">
                                    <p class="text-xs"><span class="font-mono font-bold text-citilinkDarkGreen" x-text="item.code"></span> <span class="text-gray-500" x-text="item.name"></span></p>
                                </template>
                                <span x-show="!row.to.length" class="text-gray-400">—</span>
                            </td>
                            <td class="py-3 px-3 max-w-md">
                                <p class="text-[11px] font-semibold text-gray-700" x-show="row.decree_number" x-text="'No. SK ' + row.decree_number"></p>
                                <p class="text-xs text-gray-600 whitespace-pre-line" x-text="row.note"></p>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap text-xs">
                                <p class="font-semibold text-gray-800" x-text="row.by"></p>
                                <p class="text-gray-400" x-text="row.at"></p>
                            </td>
                        </tr>
                    </template>
                    <template x-if="rows.length === 0">
                        <tr><td colspan="6" class="py-12 text-center text-gray-400 text-sm">Belum ada perubahan struktur yang dicatat.</td></tr>
                    </template>
                </tbody>
            </table>
        </div>
        <x-table-pager items="rows" label="perubahan struktur" />
    </div>
</x-app-layout>
