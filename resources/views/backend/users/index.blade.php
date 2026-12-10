{{-- Backend · Manajemen User (Super Admin) --}}
<x-app-layout>
    <x-feature-banner
        badge="BACKEND · MANAJEMEN USER"
        icon="fa-solid fa-users-gear"
        title="Manajemen User"
        description="Tambah user, atur jenis akun (User, Penanggungjawab, Administrator), Group Divisi, dan status akun. Akun Nonaktif tidak dapat login. Akun Super Admin tidak dapat dihapus; akun lain (termasuk Administrator) dapat dihapus dan dipulihkan kembali."
    >
        <x-slot name="actions">
            @include('backend.partials.export-button', ['dataset' => 'users'])
            <a href="{{ route('backend.users.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                <i class="fa-solid fa-user-plus"></i> Tambah User
            </a>
        </x-slot>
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

    <div x-data="backendUserTable(@js(['rows' => $rows]))" class="space-y-5">
        <div class="flex flex-wrap items-center gap-3">
            <div class="relative w-full max-w-sm">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="search" x-model="search" placeholder="Cari nama, email, akun Microsoft, nomor pegawai, jabatan..."
                    class="w-full pl-9 pr-3 py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
            </div>
            <select x-model="role" class="py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
                <option value="">Semua jenis akun</option>
                @foreach ($roles as $role)
                    <option value="{{ $role['value'] }}">{{ $role['label'] }}</option>
                @endforeach
            </select>
            <select x-model="status" class="py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
                <option value="current">Aktif & Nonaktif</option>
                <option value="ACTIVE">Aktif</option>
                <option value="INACTIVE">Nonaktif</option>
                <option value="DELETED">Terhapus</option>
            </select>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="bg-gray-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="py-3 px-3">User</th>
                            <th class="py-3 px-3 whitespace-nowrap">No. Pegawai</th>
                            <th class="py-3 px-3">Jabatan / Group Divisi</th>
                            <th class="py-3 px-3 whitespace-nowrap">Jenis Akun</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-3 whitespace-nowrap">Login Terakhir</th>
                            <th class="py-3 px-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="row in pager.slice(filtered)" :key="row.id">
                            <tr class="hover:bg-gray-50/80 transition" :class="row.status === 'DELETED' && 'opacity-60'">
                                <td class="py-3 px-3 min-w-[15rem]">
                                    <div class="flex items-center gap-3">
                                        <span class="relative inline-flex shrink-0 w-9 h-9 rounded-full items-center justify-center overflow-hidden bg-gradient-to-br from-citilinkDarkGreen to-emerald-600 text-white text-[11px] font-bold">
                                            <span x-text="row.initials"></span>
                                            <img x-show="row.photo_url" :src="row.photo_url" alt="" class="absolute inset-0 w-full h-full object-cover">
                                        </span>
                                        <div class="min-w-0">
                                            <p class="font-semibold text-gray-900">
                                                <span x-text="row.name"></span>
                                                <span x-show="row.is_self" class="ml-1 text-[10px] font-bold text-gray-400">(Anda)</span>
                                            </p>
                                            <p class="text-[11px] text-gray-400" x-text="row.email"></p>
                                            <p class="text-[11px] flex items-center gap-1" :class="row.microsoft_linked ? 'text-[#0078d4]' : 'text-gray-400'" :title="row.microsoft_linked ? 'Akun Microsoft terhubung' : 'Akun Microsoft belum pernah dipakai login'">
                                                <i class="fa-brands fa-microsoft text-[10px]"></i><span x-text="row.microsoft_email || '—'"></span>
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3 px-3 font-mono text-xs text-gray-600" x-text="row.employee_code || '—'"></td>
                                <td class="py-3 px-3 min-w-[12rem]">
                                    <p class="text-gray-800" x-text="row.job_title || '—'"></p>
                                    <p class="text-[11px] text-gray-400" x-text="row.department || ''"></p>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-bold"
                                        :class="row.is_super_admin ? 'bg-slate-900 text-amber-300' : (row.role === 'Admin' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700')">
                                        <i x-show="row.is_super_admin" class="fa-solid fa-shield-halved"></i>
                                        <span x-text="row.role_label || '—'"></span>
                                    </span>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span class="inline-flex px-2 py-0.5 rounded-md text-[11px] font-bold"
                                        :class="{ 'bg-emerald-50 text-emerald-700': row.status === 'ACTIVE', 'bg-orange-50 text-orange-700': row.status === 'INACTIVE', 'bg-red-50 text-red-700': row.status === 'DELETED' }"
                                        x-text="{ ACTIVE: 'Aktif', INACTIVE: 'Nonaktif', DELETED: 'Terhapus' }[row.status]"></span>
                                </td>
                                <td class="py-3 px-3 text-xs text-gray-500 whitespace-nowrap" x-text="row.last_login || '—'"></td>
                                <td class="py-3 px-3 text-right whitespace-nowrap">
                                    <template x-if="row.edit_url">
                                        <a :href="row.edit_url" class="inline-flex px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 text-xs font-semibold rounded-lg transition">Edit</a>
                                    </template>
                                    <template x-if="row.delete_url && !row.is_super_admin">
                                        <form :action="row.delete_url" method="POST" class="inline" :data-confirm="'Hapus user ' + row.name + '? Akun tidak dapat login lagi, data audit yang disusunnya tetap tersimpan.'">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="ml-1 inline-flex px-3 py-1.5 bg-white border border-red-200 hover:bg-red-50 text-red-600 text-xs font-semibold rounded-lg transition">Hapus</button>
                                        </form>
                                    </template>
                                    <template x-if="row.is_super_admin">
                                        <span class="ml-1 inline-flex items-center gap-1 px-2 py-1.5 text-[11px] text-gray-400" title="Akun Super Admin tidak dapat dihapus"><i class="fa-solid fa-lock"></i> Terkunci</span>
                                    </template>
                                    <template x-if="row.restore_url">
                                        <form :action="row.restore_url" method="POST" class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="inline-flex px-3 py-1.5 bg-white border border-emerald-200 hover:bg-emerald-50 text-emerald-700 text-xs font-semibold rounded-lg transition">Pulihkan</button>
                                        </form>
                                    </template>
                                </td>
                            </tr>
                        </template>
                        <template x-if="filtered.length === 0">
                            <tr><td colspan="7" class="py-12 text-center text-gray-400 text-sm">Tidak ada user yang cocok.</td></tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <x-table-pager label="user" />
        </div>
    </div>

    <script>
        window.backendUserTable = function (config) {
            return {
                rows: config.rows,
                search: '',
                role: '',
                status: 'current',
                pager: amsPager(),
                get filtered() {
                    const q = this.search.trim().toLowerCase();
                    return this.rows.filter(row => {
                        const statusMatch = this.status === 'current' ? row.status !== 'DELETED' : row.status === this.status;
                        return statusMatch
                            && (!this.role || (row.role || '__user') === this.role)
                            && (!q || [row.name, row.email, row.microsoft_email, row.employee_code, row.job_title, row.department, row.role_label]
                                .some(value => (value || '').toLowerCase().includes(q)));
                    });
                },
            };
        };
    </script>
</x-app-layout>
