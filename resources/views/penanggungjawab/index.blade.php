{{-- Daftar Penanggungjawab (Administrator & Super Admin): siapa yang boleh membuat Annual Audit dan dipilih sebagai Penanggungjawab-nya. --}}
<x-app-layout>
    <x-feature-banner
        badge="ADMINISTRATION · PENANGGUNGJAWAB"
        icon="fa-solid fa-user-tie"
        title="Daftar Penanggungjawab"
        description="User tidak terikat role. Penanggungjawab dipilih dari daftar ini saat Annual Audit dibuat; Penanggungjawab Annual Audit menetapkan Penyelia; Penyelia memilih Ketua Tim dan Anggota Tim saat menyusun SPT."
    />

    @if (session('success'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('success') }}
        </div>
    @endif

    <div x-data="penanggungjawabTable(@js(['rows' => $rows]))" class="space-y-5">
        <div class="flex flex-wrap items-center gap-3">
            <div class="relative w-full max-w-sm">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="search" x-model="search" placeholder="Cari nama, nomor pegawai, jabatan..."
                    class="w-full pl-9 pr-3 py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
            </div>
            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" x-model="onlyListed" class="rounded border-gray-300 text-citilinkDarkGreen focus:ring-citilinkGreen">
                Hanya yang ada di daftar ({{ $total }})
            </label>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="bg-gray-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="py-3 px-3">User</th>
                            <th class="py-3 px-3">Jabatan / Group Divisi</th>
                            <th class="py-3 px-3 whitespace-nowrap">Annual Audit</th>
                            <th class="py-3 px-3 text-right">Penanggungjawab</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="row in pager.slice(filtered)" :key="row.id">
                            <tr class="hover:bg-gray-50/80 transition" :class="!row.active && 'opacity-60'">
                                <td class="py-3 px-3 min-w-[15rem]">
                                    <div class="flex items-center gap-3">
                                        <span class="relative inline-flex shrink-0 w-9 h-9 rounded-full items-center justify-center overflow-hidden bg-gradient-to-br from-citilinkDarkGreen to-emerald-600 text-white text-[11px] font-bold">
                                            <span x-text="row.initials"></span>
                                            <img x-show="row.photo_url" :src="row.photo_url" alt="" class="absolute inset-0 w-full h-full object-cover">
                                        </span>
                                        <div class="min-w-0">
                                            <p class="font-semibold text-gray-900" x-text="row.name"></p>
                                            <p class="text-[11px] text-gray-400">
                                                <span class="font-mono" x-text="row.employee_code || '—'"></span>
                                                <span x-show="!row.active" class="ml-1 text-orange-600 font-semibold">· Nonaktif</span>
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3 px-3 min-w-[12rem]">
                                    <p class="text-gray-800" x-text="row.job_title || '—'"></p>
                                    <p class="text-[11px] text-gray-400" x-text="row.department || ''"></p>
                                </td>
                                <td class="py-3 px-3 text-xs whitespace-nowrap" :class="row.plans ? 'font-semibold text-gray-800' : 'text-gray-400'"
                                    x-text="row.plans ? row.plans + ' sebagai Penanggungjawab' : '—'"></td>
                                <td class="py-3 px-3 text-right whitespace-nowrap">
                                    <form :action="row.update_url" method="POST" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="penanggungjawab" :value="row.is_penanggungjawab ? 0 : 1">
                                        <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border transition"
                                            :class="row.is_penanggungjawab ? 'bg-emerald-50 border-emerald-200 text-emerald-800 hover:bg-red-50 hover:border-red-200 hover:text-red-700' : 'bg-white border-gray-200 text-gray-700 hover:border-citilinkGreen hover:text-citilinkDarkGreen'"
                                            :title="row.is_penanggungjawab ? 'Keluarkan dari daftar Penanggungjawab' : 'Tambahkan ke daftar Penanggungjawab'">
                                            <i class="fa-solid" :class="row.is_penanggungjawab ? 'fa-check' : 'fa-plus'"></i>
                                            <span x-text="row.is_penanggungjawab ? 'Penanggungjawab' : 'Jadikan Penanggungjawab'"></span>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        </template>
                        <template x-if="filtered.length === 0">
                            <tr><td colspan="4" class="py-12 text-center text-gray-400 text-sm">Tidak ada user yang cocok.</td></tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <x-table-pager label="user" />
        </div>
    </div>

    <script>
        window.penanggungjawabTable = function (config) {
            return {
                rows: config.rows,
                search: '',
                onlyListed: false,
                pager: amsPager(),
                get filtered() {
                    const q = this.search.trim().toLowerCase();
                    return this.rows.filter(row => (!this.onlyListed || row.is_penanggungjawab)
                        && (!q || [row.name, row.employee_code, row.job_title, row.department].some(value => (value || '').toLowerCase().includes(q))));
                },
            };
        };
    </script>
</x-app-layout>
