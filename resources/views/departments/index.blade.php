<x-app-layout>
    <x-feature-banner
        :badge="request()->routeIs('backend.*') ? 'BACKEND · MANAJEMEN GROUP DIVISI' : 'ADMINISTRATION · STRUKTUR ORGANISASI'"
        icon="fa-solid fa-building"
        title="Group Divisi"
        description="Group Divisi PT Citilink Indonesia di bawah Direktorat, beserta kode organisasi dan pejabatnya — dipakai di Annual Audit, SPT, Audit Engagement, Daftar Temuan Sementara, Recommendations, dan Reports. Kode lama tetap tersimpan sebagai Group Divisi Nonaktif."
    >
        {{-- Tambah, ubah, hapus, perubahan struktur: backend Super Admin --}}
        @can('manage-system')
            <x-slot name="actions">
                @include('backend.partials.export-button', ['dataset' => 'departments'])
                <a href="{{ route('backend.structure-changes.create') }}" class="px-4 py-2.5 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-2 border border-white/20">
                    <i class="fa-solid fa-code-branch"></i> Perubahan Struktur
                </a>
                <a href="{{ route('backend.departments.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> Tambah Group Divisi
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

    <div x-data="departmentTable(@js(['rows' => $rows]))" @keydown.escape.window="close()"
        class="space-y-5 transition-[margin] duration-200" :class="open ? 'lg:mr-[24.5rem]' : ''">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            @foreach ([
                ['Group Divisi Aktif', $departments->filter->isActive()->count(), 'text-citilinkDarkGreen border-t-citilinkDarkGreen'],
                ['Nonaktif / Kode Lama', $departments->reject->isActive()->count(), 'text-gray-500 border-t-gray-400'],
                ['Direktorat', $directorates->filter->isActive()->count(), 'text-blue-600 border-t-blue-600'],
                ['Dipakai di Audit', $departments->filter(fn ($d) => $d->audit_plans_count + $d->spts_count + $d->engagements_count + $d->findings_count > 0)->count(), 'text-orange-600 border-t-orange-500'],
            ] as [$label, $value, $tone])
                <div class="bg-white rounded-xl border border-gray-200 border-t-4 {{ $tone }} shadow-sm px-5 py-4">
                    <p class="text-3xl font-black">{{ $value }}</p>
                    <p class="text-xs text-gray-500 mt-1">{{ $label }}</p>
                </div>
            @endforeach
        </div>

        <div class="flex flex-col lg:flex-row lg:items-center gap-3">
            <div class="relative flex-1 max-w-sm">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="search" x-model="search" placeholder="Cari kode, Group Divisi, direktorat, pejabat..."
                    class="w-full pl-9 pr-3 py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
            </div>
            <select x-model="directorate" aria-label="Filter Direktorat"
                class="lg:w-64 bg-white border border-gray-200 rounded-lg text-sm py-2 focus:border-citilinkGreen focus:ring-citilinkGreen">
                <option value="">Semua Direktorat</option>
                @foreach ($directorates as $directorate)
                    <option value="{{ $directorate->id }}">{{ $directorate->label }}{{ $directorate->isActive() ? '' : ' — Nonaktif' }}</option>
                @endforeach
                <option value="none">Belum ditetapkan</option>
            </select>
            <div class="flex items-center gap-1" role="tablist" aria-label="Status Group Divisi">
                @foreach (['ACTIVE' => 'Aktif', 'INACTIVE' => 'Nonaktif', 'ALL' => 'Semua'] as $value => $label)
                    <button type="button" role="tab" @click="status = '{{ $value }}'" :aria-selected="status === '{{ $value }}'"
                        class="px-3 py-1.5 rounded-md text-xs font-semibold transition"
                        :class="status === '{{ $value }}' ? 'bg-citilinkDarkGreen text-white shadow-sm' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'">
                        {{ $label }} <span class="opacity-70" x-text="'(' + countFor('{{ $value }}') + ')'"></span>
                    </button>
                @endforeach
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="bg-gray-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="py-3 px-3 w-12">No</th>
                            <th class="py-3 px-3 whitespace-nowrap">Kode Direktorat</th>
                            <th class="py-3 px-3">Direktorat</th>
                            <th class="py-3 px-3 whitespace-nowrap">Kode Group Divisi</th>
                            <th class="py-3 px-3">Group Divisi</th>
                            <th class="py-3 px-3">Pejabat</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-3">Dipakai di Modul</th>
                            <th class="py-3 px-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="row in pager.slice(filtered)" :key="row.id">
                            <tr class="hover:bg-gray-50/80 transition" :class="[open && current && current.id === row.id ? 'bg-emerald-50/70' : '', row.status === 'ACTIVE' ? '' : 'text-gray-500']">
                                <td class="py-3 px-3 text-gray-400" x-text="row.no ?? '—'"></td>
                                <td class="py-3 px-3 font-mono text-xs font-bold text-blue-700" x-text="row.directorate_code || '—'"></td>
                                <td class="py-3 px-3 min-w-[9rem]">
                                    <span x-show="row.directorate_name" x-text="row.directorate_name"></span>
                                    <span x-show="!row.directorate_name" class="text-[11px] italic text-amber-600">Belum ditetapkan</span>
                                </td>
                                <td class="py-3 px-3 font-mono text-xs font-bold whitespace-nowrap" :class="row.status === 'ACTIVE' ? 'text-citilinkDarkGreen' : 'text-gray-400 line-through'" x-text="row.code"></td>
                                <td class="py-3 px-3 min-w-[14rem]">
                                    <p class="font-semibold" :class="row.status === 'ACTIVE' ? 'text-gray-900' : 'text-gray-500'" x-text="row.name"></p>
                                    <p class="text-[11px] text-violet-700" x-show="row.current_successors.length" x-text="'Sekarang: ' + row.current_successors.join(', ')"></p>
                                </td>
                                <td class="py-3 px-3 min-w-[12rem]" x-text="row.position || '—'"></td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold"
                                        :class="row.status === 'ACTIVE' ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500'">
                                        <span class="w-1.5 h-1.5 rounded-full" :class="row.status === 'ACTIVE' ? 'bg-emerald-500' : 'bg-gray-400'"></span>
                                        <span x-text="row.status_label"></span>
                                    </span>
                                    <span class="block text-[10px] text-gray-400 mt-0.5" x-show="row.active_until" x-text="'s/d ' + row.active_until"></span>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span class="text-xs" :class="row.usage ? 'font-semibold text-orange-700' : 'text-gray-400'" :title="row.usage_detail"
                                        x-text="row.usage ? row.usage + ' data audit' : '—'"></span>
                                    <span class="block text-[10px] text-gray-400" x-show="row.users" x-text="row.users + ' user'"></span>
                                </td>
                                <td class="py-3 px-3 text-right whitespace-nowrap">
                                    <button type="button" @click="show(row)" :aria-label="'View ' + row.code"
                                        class="px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-semibold rounded-lg transition">View</button>
                                    @can('manage-system')
                                    <a :href="row.edit_url" class="ml-1 px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-semibold rounded-lg transition">Edit</a>
                                    <form :action="row.delete_url" method="POST" class="inline" :data-confirm="'Hapus Group Divisi ' + row.name + '?'">
                                        @csrf @method('DELETE')
                                        <button class="ml-1 px-3 py-1.5 bg-white border border-gray-200 hover:border-red-300 text-red-600 text-xs font-semibold rounded-lg transition disabled:opacity-40"
                                            :disabled="row.usage > 0 || row.users > 0 || row.predecessors.length > 0 || row.successors.length > 0"
                                            :title="row.usage || row.users ? 'Masih dipakai: ' + row.usage_detail + ' — nonaktifkan lewat Perubahan Struktur' : 'Hapus'">Delete</button>
                                    </form>
                                    @endcan
                                </td>
                            </tr>
                        </template>
                        <template x-if="filtered.length === 0">
                            <tr><td colspan="9" class="py-12 text-center text-gray-400 text-sm">Tidak ada Group Divisi yang cocok.</td></tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <x-table-pager label="Group Divisi" />
        </div>

        <!-- ============================================================ SIDE PANEL: DETAIL GROUP DIVISI -->
        <aside x-show="open" x-cloak
            x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
            x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
            class="fixed top-20 right-0 bottom-0 z-30 w-full sm:w-[26rem] bg-white border-l border-gray-200 shadow-2xl flex flex-col"
            role="complementary" aria-label="Detail Group Divisi">

            <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 shrink-0">
                <h2 class="text-sm font-black text-gray-900">Detail Group Divisi</h2>
                <button type="button" @click="close()" aria-label="Close" title="Close"
                    class="w-8 h-8 rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-800 flex items-center justify-center transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <template x-if="current">
                <div class="flex-1 flex flex-col min-h-0">
                    <div class="flex-1 overflow-y-auto px-5 py-4 space-y-5">
                        <div>
                            <p class="font-mono text-xs font-bold text-citilinkDarkGreen">
                                <span x-text="current.directorate_code || '—'"></span> · <span x-text="current.code"></span>
                            </p>
                            <h3 class="mt-1 text-base font-extrabold text-gray-900 leading-snug" x-text="current.name"></h3>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold"
                                    :class="current.status === 'ACTIVE' ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500'" x-text="current.status_label"></span>
                                <span class="inline-flex px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[11px] font-semibold" x-text="current.manual_type || '—'"></span>
                            </div>
                        </div>

                        <div>
                            <h4 class="text-[10px] font-bold uppercase tracking-widest text-gray-500 mb-1.5">Informasi Group Divisi</h4>
                            <dl class="divide-y divide-gray-100 border border-gray-100 rounded-lg text-xs">
                                <template x-for="[label, value] in infoRows()" :key="label">
                                    <div class="grid grid-cols-[8.5rem_1fr] gap-2 px-3 py-2">
                                        <dt class="text-gray-500" x-text="label"></dt>
                                        <dd class="font-semibold text-gray-800 break-words whitespace-pre-line" x-text="value"></dd>
                                    </div>
                                </template>
                            </dl>
                        </div>

                        {{-- Lineage dari Perubahan Struktur --}}
                        <div x-show="current.predecessors.length || current.successors.length">
                            <h4 class="text-[10px] font-bold uppercase tracking-widest text-gray-500 mb-1.5">Perubahan Struktur</h4>
                            <dl class="divide-y divide-gray-100 border border-violet-100 bg-violet-50/40 rounded-lg text-xs">
                                <div class="grid grid-cols-[8.5rem_1fr] gap-2 px-3 py-2" x-show="current.predecessors.length">
                                    <dt class="text-gray-500">Pendahulu</dt>
                                    <dd class="font-mono font-semibold text-gray-800" x-text="current.predecessors.join(', ')"></dd>
                                </div>
                                <div class="grid grid-cols-[8.5rem_1fr] gap-2 px-3 py-2" x-show="current.successors.length">
                                    <dt class="text-gray-500">Penerus</dt>
                                    <dd class="font-mono font-semibold text-gray-800" x-text="current.successors.join(', ')"></dd>
                                </div>
                                <div class="grid grid-cols-[8.5rem_1fr] gap-2 px-3 py-2" x-show="current.current_successors.length">
                                    <dt class="text-gray-500">Sekarang menjadi</dt>
                                    <dd class="font-mono font-bold text-violet-700" x-text="current.current_successors.join(', ')"></dd>
                                </div>
                            </dl>
                        </div>

                        <x-history-timeline />
                    </div>

                    @can('manage-system')
                        <div class="shrink-0 border-t border-gray-100 px-5 py-3 grid grid-cols-2 gap-2">
                            <a :href="current.edit_url" class="py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg transition flex items-center justify-center gap-1.5">
                                <i class="fa-solid fa-pen"></i> Edit Group Divisi
                            </a>
                            <a :href="@js(route('backend.structure-changes.create')) + '?from=' + current.id + '&type=' + (current.status === 'ACTIVE' ? 'rename' : 'reactivate')"
                                class="py-2.5 bg-white border border-violet-200 hover:bg-violet-50 text-violet-700 text-xs font-bold rounded-lg transition flex items-center justify-center gap-1.5">
                                <i class="fa-solid fa-code-branch"></i> Perubahan Struktur
                            </a>
                        </div>
                    @endcan
                </div>
            </template>
        </aside>
    </div>

    <script>
        window.departmentTable = function (config) {
            return {
                rows: config.rows,
                search: '',
                status: 'ACTIVE',
                directorate: '',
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
                infoRows() {
                    const row = this.current;
                    const period = [row.active_from ? 'sejak ' + row.active_from : null, row.active_until ? 's/d ' + row.active_until : null].filter(Boolean).join(' ');
                    return [
                        ['No', row.no ?? '—'],
                        ['Kode Direktorat', row.directorate_code || '—'],
                        ['Direktorat', row.directorate_name || 'Belum ditetapkan'],
                        ['Kode Group Divisi', row.code],
                        ['Group Divisi', row.name],
                        ['Position (Pejabat)', row.position || '—'],
                        ['Status', row.status_label],
                        ['Periode Aktif', period || '—'],
                        ['Manual Type', row.manual_type || '—'],
                        ['Keterangan', row.description || '—'],
                        ['Dipakai di Modul', row.usage ? row.usage_detail : 'Belum dipakai'],
                        ['User', row.users ? row.users + ' user' : '—'],
                    ];
                },
                matches(row, ignoreStatus = false) {
                    const q = this.search.trim().toLowerCase();
                    const byText = !q || [row.code, row.name, row.position, row.directorate_code, row.directorate_name, ...row.predecessors, ...row.current_successors]
                        .some(value => (value || '').toLowerCase().includes(q));
                    const byDirectorate = !this.directorate
                        || (this.directorate === 'none' ? !row.directorate_id : String(row.directorate_id) === this.directorate);
                    const byStatus = ignoreStatus || this.status === 'ALL' || row.status === this.status;
                    return byText && byDirectorate && byStatus;
                },
                countFor(status) {
                    return this.rows.filter(row => this.matches(row, true) && (status === 'ALL' || row.status === status)).length;
                },
                get filtered() {
                    return this.rows.filter(row => this.matches(row));
                },
            };
        };
    </script>
</x-app-layout>
