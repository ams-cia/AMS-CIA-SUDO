@use('App\Models\Finding')
<x-app-layout>
    @php
        $levelClasses = [
            'Critical' => 'bg-red-100 text-red-700',
            'High' => 'bg-orange-50 text-orange-700',
            'Medium' => 'bg-amber-100 text-amber-800',
            'Low' => 'bg-green-50 text-green-700',
        ];
        $levelBars = ['Critical' => 'border-l-red-600', 'High' => 'border-l-orange-500', 'Medium' => 'border-l-amber-400', 'Low' => 'border-l-green-500'];
        $select = 'bg-white border border-gray-200 rounded-lg text-sm py-2 focus:border-citilinkGreen focus:ring-citilinkGreen';
    @endphp

    <x-feature-banner
        badge="AUDIT BANK"
        icon="fa-solid fa-building-columns"
        title="Audit Bank"
        description="Bank data temuan audit lintas engagement dan tahun — referensi kondisi, kriteria, sebab, rekomendasi, dan lampiran temuan terdahulu per Direktorat, Group Divisi, Klasifikasi Temuan, Risk Level, dan Audit Finding."
    >
        <x-slot name="actions">
            <a href="{{ route('findings.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-magnifying-glass-chart"></i> Daftar Temuan Sementara
            </a>
        </x-slot>
    </x-feature-banner>

    <div x-data="auditBank(@js(['rows' => $rows]))" class="space-y-5">
        <!-- Ringkasan -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="grid grid-cols-2 gap-4">
                <div class="bg-white rounded-xl border border-gray-200 border-t-4 border-t-citilinkDarkGreen shadow-sm px-5 py-4">
                    <p class="text-3xl font-black text-citilinkDarkGreen">{{ $rows->count() }}</p>
                    <p class="text-xs text-gray-500 mt-1">Temuan di Bank</p>
                </div>
                <div class="bg-white rounded-xl border border-gray-200 border-t-4 border-t-sky-600 shadow-sm px-5 py-4">
                    <p class="text-3xl font-black text-sky-700">{{ $engagementCount }}</p>
                    <p class="text-xs text-gray-500 mt-1">Engagement</p>
                </div>
                <div class="col-span-2 bg-white rounded-xl border border-gray-200 border-t-4 border-t-amber-500 shadow-sm px-5 py-4">
                    <p class="text-3xl font-black text-amber-600" x-text="filtered.length"></p>
                    <p class="text-xs text-gray-500 mt-1">Sesuai filter</p>
                </div>
            </div>
            <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase mb-3">Temuan per Klasifikasi</p>
                @forelse ($byClassification as $label => $count)
                    <button type="button" @click="classification = classification === @js($label) ? '' : @js($label)"
                        class="w-full flex items-center gap-3 py-1 text-xs text-left group">
                        <span class="w-56 shrink-0 truncate text-gray-700 group-hover:text-citilinkDarkGreen" :class="classification === @js($label) && 'font-bold text-citilinkDarkGreen'">{{ $label }}</span>
                        <span class="flex-1 h-2 rounded-full bg-gray-100 overflow-hidden">
                            <span class="block h-full rounded-full bg-citilinkDarkGreen" style="width: {{ round($count / max($byClassification->max(), 1) * 100) }}%"></span>
                        </span>
                        <span class="w-8 text-right font-bold text-gray-800">{{ $count }}</span>
                    </button>
                @empty
                    <p class="text-xs text-gray-400">Belum ada temuan yang diklasifikasikan.</p>
                @endforelse
            </div>
        </div>

        <!-- Filter -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="search" x-model="search" placeholder="Cari judul, kondisi, kriteria, sebab, rekomendasi, engagement..."
                    class="w-full pl-9 pr-3 py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-2">
                <select x-model="year" class="{{ $select }}" aria-label="Tahun">
                    <option value="">Semua Tahun</option>
                    @foreach ($years as $year)
                        <option value="{{ $year }}">{{ $year }}</option>
                    @endforeach
                </select>
                <select x-model="directorate" class="{{ $select }}" aria-label="Direktorat">
                    <option value="">Semua Direktorat</option>
                    @foreach ($directorates as $directorate)
                        <option value="{{ $directorate->id }}">{{ $directorate->label }}</option>
                    @endforeach
                </select>
                <select x-model="division" class="{{ $select }}" aria-label="Group Divisi">
                    <option value="">Semua Group Divisi</option>
                    @foreach ($divisions as $division)
                        <option value="{{ $division->id }}">{{ $division->option_label }}</option>
                    @endforeach
                </select>
                <select x-model="classification" class="{{ $select }}" aria-label="Klasifikasi Temuan">
                    <option value="">Semua Klasifikasi</option>
                    @foreach ($classifications as $option)
                        <option value="{{ $option }}">{{ $option }}</option>
                    @endforeach
                </select>
                <select x-model="risk" class="{{ $select }}" aria-label="Risk Level">
                    <option value="">Semua Risk Level</option>
                    @foreach (Finding::SEVERITIES as $label)
                        <option value="{{ $label }}">{{ $label }}</option>
                    @endforeach
                </select>
                <select x-model="funding" class="{{ $select }}" aria-label="Audit Finding">
                    <option value="">Semua Audit Finding</option>
                    @foreach ($fundings as $option)
                        <option value="{{ $option }}">{{ $option }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-center justify-between text-[11px] text-gray-500">
                <span><span x-text="filtered.length"></span> dari {{ $rows->count() }} temuan</span>
                <button type="button" x-show="active" x-cloak @click="reset()" class="font-bold text-citilinkDarkGreen hover:underline">Reset filter</button>
            </div>
        </div>

        <!-- Daftar temuan -->
        <div class="space-y-3">
            <template x-for="row in filtered" :key="row.id">
                <div class="bg-white rounded-xl border border-gray-200 border-l-4 shadow-sm" :class="levelBars[row.risk]" x-data="{ open: false }">
                    <div class="p-4 flex flex-wrap items-start gap-3">
                        <div class="flex-1 min-w-[16rem]">
                            <div class="flex flex-wrap items-center gap-2 text-[11px]">
                                <span class="font-mono font-bold text-citilinkDarkGreen" x-text="row.code"></span>
                                <span class="text-gray-300">·</span>
                                <span class="font-mono text-gray-500" x-text="row.engagement || '-'"></span>
                                <span class="text-gray-300">·</span>
                                <span class="text-gray-500" x-text="row.year"></span>
                                <span class="px-1.5 py-0.5 rounded font-bold" :class="levelClasses[row.risk]" x-text="row.risk"></span>
                                <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-semibold" x-text="row.stage"></span>
                            </div>
                            <p class="mt-1 font-bold text-gray-900 leading-snug" x-text="row.title"></p>
                            <p class="text-xs text-gray-500 mt-0.5" x-text="row.engagement_title || ''"></p>
                            <div class="mt-2 flex flex-wrap gap-1.5 text-[11px]">
                                <span x-show="row.classification" class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 font-semibold"><i class="fa-solid fa-tag mr-1"></i><span x-text="row.classification"></span></span>
                                <span x-show="row.directorate" class="px-2 py-0.5 rounded-full bg-sky-50 text-sky-800"><i class="fa-solid fa-sitemap mr-1"></i><span x-text="row.directorate"></span></span>
                                <span x-show="row.divisions" class="px-2 py-0.5 rounded-full bg-violet-50 text-violet-800"><i class="fa-solid fa-people-group mr-1"></i><span x-text="row.divisions"></span></span>
                                <span x-show="row.funding" class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800"><i class="fa-solid fa-coins mr-1"></i><span x-text="row.funding"></span></span>
                                <span x-show="row.attachments" class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-700"><i class="fa-solid fa-paperclip mr-1"></i><span x-text="row.attachments + ' lampiran'"></span></span>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="open = !open" class="px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-semibold rounded-lg">
                                <span x-text="open ? 'Tutup' : 'Uraian'"></span> <i class="fa-solid fa-chevron-down text-[9px] ml-1 transition" :class="open && 'rotate-180'"></i>
                            </button>
                            <a :href="row.url" class="px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg">Detail</a>
                        </div>
                    </div>
                    <div x-show="open" x-cloak class="border-t border-gray-100 px-4 py-3 grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <template x-for="[key, label] in sections" :key="key">
                            <div>
                                <p class="font-bold text-gray-700 mb-0.5" x-text="label"></p>
                                <p class="text-gray-600 whitespace-pre-line leading-relaxed" x-text="row[key] || '-'"></p>
                            </div>
                        </template>
                    </div>
                </div>
            </template>

            <div x-show="filtered.length === 0" class="bg-white rounded-xl border border-gray-200 shadow-sm py-14 text-center text-gray-400 text-sm">
                <i class="fa-solid fa-building-columns text-2xl mb-2 block"></i>
                <span x-text="rows.length ? 'Tidak ada temuan yang cocok dengan filter.' : 'Audit Bank masih kosong. Temuan yang dicatat di Daftar Temuan Sementara otomatis masuk ke sini.'"></span>
            </div>
        </div>
    </div>

    <script>
        window.auditBank = function (config) {
            return {
                rows: config.rows,
                search: '',
                year: '',
                directorate: '',
                division: '',
                classification: '',
                risk: '',
                funding: '',
                levelClasses: @js($levelClasses),
                levelBars: @js($levelBars),
                sections: [['kondisi', 'Kondisi'], ['kriteria', 'Kriteria'], ['sebab', 'Sebab'], ['rekomendasi', 'Rekomendasi']],

                get active() {
                    return !!(this.search || this.year || this.directorate || this.division || this.classification || this.risk || this.funding);
                },

                get filtered() {
                    const q = this.search.trim().toLowerCase();

                    return this.rows.filter(row =>
                        (!this.year || row.year === this.year) &&
                        (!this.directorate || row.directorate_id === this.directorate) &&
                        (!this.division || row.division_ids.includes(this.division)) &&
                        (!this.classification || row.classification === this.classification) &&
                        (!this.risk || row.risk === this.risk) &&
                        (!this.funding || row.funding === this.funding) &&
                        (!q || [row.code, row.title, row.engagement, row.engagement_title, row.department, row.directorate, row.divisions,
                            row.classification, row.kondisi, row.kriteria, row.sebab, row.rekomendasi]
                            .some(value => (value || '').toLowerCase().includes(q)))
                    );
                },

                reset() {
                    this.search = this.year = this.directorate = this.division = this.classification = this.risk = this.funding = '';
                },
            };
        };
    </script>
</x-app-layout>
