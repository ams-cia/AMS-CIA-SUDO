<x-app-layout>
    <x-feature-banner
        :badge="request()->routeIs('backend.*') ? 'BACKEND · MANAJEMEN DIREKTORAT' : 'ADMINISTRATION · STRUKTUR ORGANISASI'"
        icon="fa-solid fa-sitemap"
        title="Direktorat"
        description="Direktorat PT Citilink Indonesia beserta Group Divisi di bawahnya. Laporan audit selalu mengikuti direktorat Group Divisi saat ini."
    >
        @can('manage-system')
            <x-slot name="actions">
                @include('backend.partials.export-button', ['dataset' => 'directorates'])
                <a href="{{ route('backend.directorates.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> Tambah Direktorat
                </a>
            </x-slot>
        @endcan
    </x-feature-banner>

    @if (session('success'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('success') }}
        </div>
    @endif
    @if (session('error'))
        <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-sm flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation"></i> {{ session('error') }}
        </div>
    @endif

    @if ($unassigned->isNotEmpty())
        <div class="mb-5 bg-amber-50 border border-amber-200 text-amber-800 rounded-lg p-4 text-xs" data-unassigned>
            <p class="font-bold"><i class="fa-solid fa-triangle-exclamation mr-1"></i> {{ $unassigned->count() }} Group Divisi aktif belum ditetapkan direktoratnya</p>
            <p class="mt-1 font-mono">{{ $unassigned->pluck('code')->implode(', ') }}</p>
        </div>
    @endif

    <div x-data="directorateTable(@js(['rows' => $rows]))" @keydown.escape.window="close()"
        class="space-y-5 transition-[margin] duration-200" :class="open ? 'lg:mr-[24.5rem]' : ''">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="bg-gray-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="py-3 px-3 w-12">No</th>
                            <th class="py-3 px-3 whitespace-nowrap">Kode Direktorat</th>
                            <th class="py-3 px-3">Direktorat</th>
                            <th class="py-3 px-3">Pejabat</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-3 whitespace-nowrap">Group Divisi Aktif</th>
                            <th class="py-3 px-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="row in pager.slice(rows)" :key="row.id">
                            <tr class="hover:bg-gray-50/80 transition" :class="open && current && current.id === row.id ? 'bg-emerald-50/70' : ''">
                                <td class="py-3 px-3 text-gray-400" x-text="row.no ?? '—'"></td>
                                <td class="py-3 px-3 font-mono text-xs font-bold text-blue-700" x-text="row.code"></td>
                                <td class="py-3 px-3 font-semibold text-gray-900" x-text="row.name"></td>
                                <td class="py-3 px-3 text-gray-700" x-text="row.position || '—'"></td>
                                <td class="py-3 px-3">
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold"
                                        :class="row.status === 'ACTIVE' ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500'" x-text="row.status_label"></span>
                                </td>
                                <td class="py-3 px-3 text-gray-700">
                                    <span class="font-bold" x-text="row.active_groups"></span>
                                    <span class="text-[11px] text-gray-400" x-show="row.groups.length > row.active_groups" x-text="'(+' + (row.groups.length - row.active_groups) + ' nonaktif)'"></span>
                                </td>
                                <td class="py-3 px-3 text-right whitespace-nowrap">
                                    <button type="button" @click="show(row)" :aria-label="'View ' + row.code"
                                        class="px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-semibold rounded-lg transition">View</button>
                                    @can('manage-system')
                                        <a :href="row.edit_url" class="ml-1 px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-semibold rounded-lg transition">Edit</a>
                                        <form :action="row.delete_url" method="POST" class="inline" :data-confirm="'Hapus Direktorat ' + row.code + '?'">
                                            @csrf @method('DELETE')
                                            <button class="ml-1 px-3 py-1.5 bg-white border border-gray-200 hover:border-red-300 text-red-600 text-xs font-semibold rounded-lg transition disabled:opacity-40"
                                                :disabled="row.groups.length > 0 || row.findings > 0" :title="row.groups.length || row.findings ? 'Masih dipakai Group Divisi / Temuan' : 'Hapus'">Delete</button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        </template>
                        <template x-if="rows.length === 0">
                            <tr><td colspan="7" class="py-12 text-center text-gray-400 text-sm">Belum ada Direktorat.</td></tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <x-table-pager items="rows" label="Direktorat" />
        </div>

        <!-- ============================================================ SIDE PANEL: DETAIL DIREKTORAT -->
        <aside x-show="open" x-cloak
            x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
            x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
            class="fixed top-20 right-0 bottom-0 z-30 w-full sm:w-[26rem] bg-white border-l border-gray-200 shadow-2xl flex flex-col"
            role="complementary" aria-label="Detail Direktorat">
            <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 shrink-0">
                <h2 class="text-sm font-black text-gray-900">Detail Direktorat</h2>
                <button type="button" @click="close()" aria-label="Close" title="Close"
                    class="w-8 h-8 rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-800 flex items-center justify-center transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <template x-if="current">
                <div class="flex-1 flex flex-col min-h-0">
                    <div class="flex-1 overflow-y-auto px-5 py-4 space-y-5">
                        <div>
                            <p class="font-mono text-xs font-bold text-blue-700" x-text="current.code"></p>
                            <h3 class="mt-1 text-base font-extrabold text-gray-900" x-text="current.name"></h3>
                            <p class="text-xs text-gray-500" x-text="current.position || ''"></p>
                            <p class="text-xs text-gray-600 mt-2 whitespace-pre-line" x-show="current.description" x-text="current.description"></p>
                        </div>

                        <div>
                            <h4 class="text-[10px] font-bold uppercase tracking-widest text-gray-500 mb-1.5">
                                Group Divisi <span class="text-gray-400" x-text="'(' + current.groups.length + ')'"></span>
                            </h4>
                            <p x-show="current.groups.length === 0" class="text-xs text-gray-400">Belum ada Group Divisi.</p>
                            <ul class="divide-y divide-gray-100 border border-gray-100 rounded-lg text-xs" x-show="current.groups.length">
                                <template x-for="group in current.groups" :key="group.code">
                                    <li class="flex items-center gap-2 px-3 py-2" :class="group.active ? '' : 'text-gray-400'">
                                        <span class="font-mono font-bold w-20 shrink-0" :class="group.active ? 'text-citilinkDarkGreen' : 'line-through'" x-text="group.code"></span>
                                        <span class="flex-1" x-text="group.name"></span>
                                        <span x-show="!group.active" class="text-[10px] font-bold">Nonaktif</span>
                                    </li>
                                </template>
                            </ul>
                        </div>

                        <x-history-timeline />
                    </div>

                    @can('manage-system')
                        <div class="shrink-0 border-t border-gray-100 px-5 py-3">
                            <a :href="current.edit_url" class="w-full py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg transition flex items-center justify-center gap-1.5">
                                <i class="fa-solid fa-pen"></i> Edit Direktorat
                            </a>
                        </div>
                    @endcan
                </div>
            </template>
        </aside>
    </div>

    <script>
        window.directorateTable = function (config) {
            return {
                rows: config.rows,
                open: false,
                current: null,
                pager: amsPager(),
                show(row) {
                    this.current = row;
                    this.open = true;
                },
                close() {
                    this.open = false;
                },
            };
        };
    </script>
</x-app-layout>
