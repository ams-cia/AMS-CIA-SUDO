@use('App\Models\Finding')
<x-app-layout>
    @php
        $levelClasses = [
            'Extreme' => 'bg-red-50 text-red-700 border border-red-200',
            'High' => 'bg-orange-50 text-orange-700 border border-orange-200',
            'Medium' => 'bg-amber-50 text-amber-800 border border-amber-200',
            'Low' => 'bg-green-50 text-green-700 border border-green-200',
        ];
        $levelBars = ['Extreme' => 'border-l-red-600', 'High' => 'border-l-orange-500', 'Medium' => 'border-l-amber-400', 'Low' => 'border-l-green-500'];
        $levelDots = ['Extreme' => 'bg-red-600', 'High' => 'bg-orange-500', 'Medium' => 'bg-amber-400', 'Low' => 'bg-green-500'];
        $levelTones = ['Extreme' => 'aa-tone-red', 'High' => 'aa-tone-orange', 'Medium' => 'aa-tone-amber', 'Low' => 'aa-tone-green'];

        // Ringkasan bank (seluruh temuan yang boleh dilihat user)
        $total = $rows->count();
        $riskCounts = $rows->countBy('risk');
        $highRisk = ($riskCounts['Extreme'] ?? 0) + ($riskCounts['High'] ?? 0);
        $withAttachments = $rows->filter(fn ($row) => ($row['attachments'] ?? 0) > 0)->count();
        $share = fn ($value) => $total ? (int) round($value / $total * 100) : 0;
        // Semua klasifikasi baku tetap tampil (termasuk yang 0), terbanyak di atas
        $classCounts = $classifications->mapWithKeys(fn ($label) => [$label => (int) ($byClassification[$label] ?? 0)])->sortDesc();
        $classMax = max($classCounts->max() ?? 0, 1);
    @endphp

    <x-feature-banner
        badge="TEMUAN AUDIT · BANK TEMUAN"
        icon="fa-solid fa-magnifying-glass-chart"
        title="Bank Temuan"
        description="Bank data temuan audit lintas engagement dan tahun — referensi kondisi, kriteria, sebab, rekomendasi, dan lampiran temuan terdahulu per Direktorat, Group Divisi, Klasifikasi Temuan, Risk Level, dan Audit Finding."
    />

    @include('findings.partials.tabs', ['active' => 'bank'])

    <div x-data="auditBank(@js(['rows' => $rows]))" class="ams-aa3d ams-list3d space-y-6">
        {{-- Ringkasan 3D + sebaran klasifikasi & risk (klik untuk menyaring) --}}
        <div class="grid grid-cols-1 xl:grid-cols-5 gap-4">
            <div class="xl:col-span-2 grid grid-cols-2 gap-4 content-start">
                <x-list3d.kpi tone="aa-tone-brand" label="Temuan di Bank" :value="$total" icon="fa-building-columns"
                    :hint="'Lintas '.$years->count().' tahun'" :bar="$total ? 100 : 0" :bar-label="$years->count().' thn'"
                    x-on:click="reset()" active="!active" />
                <x-list3d.kpi tone="aa-tone-sky" label="Engagement" :value="$engagementCount" icon="fa-diagram-project"
                    hint="Sumber temuan" :delay="60" static />
                {{-- Sesuai filter: angka hidup mengikuti pencarian & filter --}}
                <div class="aa-card aa-kpi aa-tone-amber" style="animation-delay: 120ms" data-bank-filtered>
                    <div class="flex items-start justify-between gap-3">
                        <p class="aa-kpi-value" x-text="filtered.length">{{ $total }}</p>
                        <span class="aa-icon aa-icon-sm" aria-hidden="true"><i class="fa-solid fa-filter"></i></span>
                    </div>
                    <p class="mt-2 aa-kpi-label">Sesuai filter</p>
                    <p class="mt-0.5 text-[10px] text-gray-400 truncate" x-text="active ? 'Filter aktif' : 'Tanpa filter'">Tanpa filter</p>
                    <div class="mt-2 flex items-center gap-2">
                        <div class="aa-kpi-track flex-1"><div class="aa-kpi-fill transition-[width] duration-500" :style="'width: ' + (rows.length ? Math.round(filtered.length / rows.length * 100) : 0) + '%'" style="width: {{ $total ? 100 : 0 }}%"></div></div>
                        <span class="text-[10px] font-bold text-gray-400 tabular-nums whitespace-nowrap" x-text="(rows.length ? Math.round(filtered.length / rows.length * 100) : 0) + '%'"></span>
                    </div>
                </div>
                <x-list3d.kpi tone="aa-tone-red" label="Extreme / High" :value="$highRisk" icon="fa-triangle-exclamation"
                    :hint="$withAttachments.' temuan berlampiran'" :bar="$share($highRisk)" :delay="180" static />
            </div>

            <div class="xl:col-span-3 aa-card p-5 flex flex-col" style="animation-delay: 240ms">
                <div class="flex items-center justify-between gap-3 mb-3">
                    <h3 class="font-bold text-gray-800 text-sm flex items-center gap-2.5">
                        <span class="aa-icon aa-icon-sm aa-tone-deep"><i class="fa-solid fa-tags"></i></span> Temuan per Klasifikasi
                    </h3>
                    <span class="text-[10px] font-semibold text-gray-400">{{ $byClassification->sum() }} dari {{ $total }} temuan terklasifikasi · klik untuk menyaring</span>
                </div>
                <div class="space-y-1">
                    @forelse ($classCounts as $label => $count)
                        <button type="button" @click="classification = classification === @js($label) ? '' : @js($label)" @disabled(! $count)
                            class="bank-class w-full flex items-center gap-3 px-2 py-1.5 rounded-lg text-xs text-left transition"
                            :class="classification === @js($label) ? 'is-active' : ''">
                            <span class="w-44 sm:w-56 shrink-0 truncate font-semibold {{ $count ? 'text-gray-700' : 'text-gray-400' }}" title="{{ $label }}">{{ $label }}</span>
                            <span class="aa-bar flex-1">
                                <span class="aa-bar-fill block bg-gradient-to-r from-emerald-400 to-citilinkDarkGreen" style="width: {{ round($count / $classMax * 100) }}%; animation-delay: {{ 300 + $loop->index * 80 }}ms"></span>
                            </span>
                            <span class="w-14 text-right tabular-nums"><strong class="text-gray-800">{{ $count }}</strong> <span class="text-[10px] text-gray-400">{{ $share($count) }}%</span></span>
                        </button>
                    @empty
                        <p class="text-xs text-gray-400 py-2">Belum ada klasifikasi temuan.</p>
                    @endforelse
                </div>

                {{-- Sebaran Risk Level --}}
                @if ($total)
                    <div class="mt-auto pt-4">
                        <div class="pt-3 border-t border-gray-100">
                            <p class="text-[10.5px] font-extrabold uppercase tracking-widest text-gray-400 mb-2">Sebaran Risk Level</p>
                            <div class="flex h-3 rounded-full overflow-hidden bg-gray-100 shadow-inner">
                                @foreach (Finding::SEVERITIES as $level)
                                    @if ($riskCounts[$level] ?? 0)
                                        <button type="button" @click="risk = risk === @js($level) ? '' : @js($level)" title="{{ $level }}: {{ $riskCounts[$level] }}"
                                            class="{{ $levelDots[$level] }} border-r-2 border-white/60 last:border-r-0 hover:brightness-110 transition"
                                            :class="risk && risk !== @js($level) ? 'opacity-30' : ''"
                                            style="width: {{ $riskCounts[$level] / $total * 100 }}%"></button>
                                    @endif
                                @endforeach
                            </div>
                            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-gray-600">
                                @foreach (Finding::SEVERITIES as $level)
                                    <button type="button" @click="risk = risk === @js($level) ? '' : @js($level)" class="inline-flex items-center gap-1.5 hover:text-citilinkDarkGreen"
                                        :class="risk === @js($level) && 'font-bold text-citilinkDarkGreen'">
                                        <span class="w-2 h-2 rounded-full {{ $levelDots[$level] }}"></span>{{ $level }} <strong class="tabular-nums">{{ $riskCounts[$level] ?? 0 }}</strong>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <div class="aa-card overflow-hidden" style="animation-delay: 300ms">
            {{-- Panel filter --}}
            <div class="aa-table-head p-4 space-y-3.5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-bold text-gray-800 text-sm flex items-center gap-2.5"><span class="aa-icon aa-icon-sm aa-tone-brand"><i class="fa-solid fa-book-open"></i></span> Referensi Temuan Terdahulu</h3>
                    <span class="px-2.5 py-1 rounded-full bg-white/80 border border-gray-200 text-[11px] font-semibold text-gray-600 shadow-sm"><i class="fa-solid fa-list-ol mr-1 text-citilinkDarkGreen"></i><strong class="text-gray-700" x-text="filtered.length">{{ $total }}</strong> dari {{ $total }} temuan</span>
                </div>
                <div class="flex flex-col lg:flex-row gap-3">
                    <div class="relative flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input type="search" x-model="search" placeholder="Cari judul, kondisi, kriteria, sebab, rekomendasi, engagement..." aria-label="Cari temuan"
                            class="w-full pl-8 border border-gray-200 rounded-lg text-xs py-2 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                    </div>
                    <button type="button" @click="reset()" :disabled="!active" title="Hapus pencarian & filter"
                        class="lg:w-32 min-h-[2.5rem] inline-flex items-center justify-center gap-1.5 px-4 bg-white border rounded-xl text-xs font-bold transition"
                        :class="active ? 'border-gray-300 text-gray-700 hover:border-red-300 hover:text-red-600' : 'border-gray-200 text-gray-400 cursor-default'">
                        <i class="fa-solid fa-xmark"></i> Reset
                    </button>
                </div>
                <div class="aa-tabs-fill flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Filter risiko">
                    <span class="aa-tabs-label text-[10px] font-bold uppercase tracking-wider text-gray-400">Risk</span>
                    @foreach (['' => 'Semua', ...array_combine(Finding::SEVERITIES, Finding::SEVERITIES)] as $value => $label)
                        <button type="button" @click="risk = @js($value)" role="tab" :aria-selected="risk === @js($value)"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[11px] font-bold border transition">
                            @if ($value !== '')<span class="w-1.5 h-1.5 rounded-full {{ $levelDots[$value] }}"></span>@else<i class="fa-solid fa-layer-group text-[10px]"></i>@endif
                            {{ $label }} <span>{{ $value === '' ? $total : ($riskCounts[$value] ?? 0) }}</span>
                        </button>
                    @endforeach
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5 gap-2.5">
                    <select x-model="year" class="w-full border border-gray-200 rounded-lg text-xs py-2 pl-3 pr-8" aria-label="Tahun">
                        <option value="">Semua Tahun</option>
                        @foreach ($years as $year)
                            <option value="{{ $year }}">Tahun {{ $year }}</option>
                        @endforeach
                    </select>
                    <select x-model="directorate" class="w-full border border-gray-200 rounded-lg text-xs py-2 pl-3 pr-8" aria-label="Direktorat">
                        <option value="">Semua Direktorat</option>
                        @foreach ($directorates as $directorate)
                            <option value="{{ $directorate->id }}">{{ $directorate->label }}</option>
                        @endforeach
                    </select>
                    <select x-model="division" class="w-full border border-gray-200 rounded-lg text-xs py-2 pl-3 pr-8" aria-label="Group Divisi">
                        <option value="">Semua Group Divisi</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}">{{ $division->option_label }}</option>
                        @endforeach
                    </select>
                    <select x-model="classification" class="w-full border border-gray-200 rounded-lg text-xs py-2 pl-3 pr-8" aria-label="Klasifikasi Temuan">
                        <option value="">Semua Klasifikasi</option>
                        @foreach ($classifications as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                    <select x-model="funding" class="w-full border border-gray-200 rounded-lg text-xs py-2 pl-3 pr-8" aria-label="Audit Finding">
                        <option value="">Semua Audit Finding</option>
                        @foreach ($fundings as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Daftar temuan (10 per halaman) --}}
            <div>
                <template x-for="(row, index) in pager.slice(filtered)" :key="row.id">
                    <article class="aa-row bank-row border-l-4 border-b border-b-gray-100" :class="levelBars[row.risk]" :style="'--i: ' + index" x-data="{ open: false }">
                        <div class="p-4 flex flex-wrap items-start gap-4">
                            <span class="aa-icon aa-icon-sm mt-0.5" :class="levelTones[row.risk] || 'aa-tone-slate'" aria-hidden="true"><i class="fa-solid fa-magnifying-glass-chart"></i></span>
                            <div class="flex-1 min-w-[16rem]">
                                <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                                    <a :href="row.url" class="aa-id text-[11px]" x-text="row.code"></a>
                                    <span class="font-mono text-gray-500" x-show="row.engagement" x-text="row.engagement"></span>
                                    <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-bold text-[10px]" x-show="row.year" x-text="'FY ' + row.year"></span>
                                    <span class="aa-pill inline-flex items-center gap-1 px-2 py-0.5 rounded-full font-bold text-[10px]" :class="levelClasses[row.risk]" x-show="row.risk">
                                        <span class="w-1.5 h-1.5 rounded-full" :class="levelDots[row.risk]"></span><span x-text="row.risk"></span>
                                    </span>
                                    <span class="aa-pill px-2 py-0.5 rounded-full bg-white border border-gray-200 text-gray-600 font-semibold text-[10px]" x-show="row.stage" x-text="row.stage"></span>
                                </div>
                                <p class="mt-1.5 font-bold text-gray-900 leading-snug text-[13.5px]" x-text="row.title"></p>
                                <p class="text-[11px] text-gray-500 mt-0.5" x-show="row.engagement_title"><i class="fa-solid fa-briefcase mr-1 text-gray-400"></i><span x-text="row.engagement_title"></span></p>
                                <div class="mt-2 flex flex-wrap gap-1.5 text-[10.5px]">
                                    <span x-show="row.classification" class="aa-pill px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 font-semibold"><i class="fa-solid fa-tag mr-1"></i><span x-text="row.classification"></span></span>
                                    <span x-show="row.directorate" class="aa-pill px-2 py-0.5 rounded-full bg-sky-50 text-sky-800"><i class="fa-solid fa-sitemap mr-1"></i><span x-text="row.directorate"></span></span>
                                    <span x-show="row.divisions" class="aa-pill px-2 py-0.5 rounded-full bg-violet-50 text-violet-800"><i class="fa-solid fa-people-group mr-1"></i><span x-text="row.divisions"></span></span>
                                    <span x-show="row.funding" class="aa-pill px-2 py-0.5 rounded-full bg-amber-50 text-amber-800"><i class="fa-solid fa-coins mr-1"></i><span x-text="row.funding"></span></span>
                                    <span x-show="row.attachments" class="aa-pill px-2 py-0.5 rounded-full bg-gray-100 text-gray-700"><i class="fa-solid fa-paperclip mr-1"></i><span x-text="row.attachments + ' lampiran'"></span></span>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" @click="open = !open" class="aa-act" :aria-expanded="open">
                                    <i class="fa-solid fa-align-left text-[10px]"></i> <span x-text="open ? 'Tutup' : 'Uraian'"></span>
                                    <i class="fa-solid fa-chevron-down text-[9px] transition-transform" :class="open && 'rotate-180'"></i>
                                </button>
                                <a :href="row.url" class="aa-act aa-act-primary"><i class="fa-solid fa-arrow-right text-[10px]"></i> Detail</a>
                            </div>
                        </div>
                        <div x-show="open" x-transition.opacity x-cloak class="px-4 pb-4 sm:pl-[4.25rem]">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                                <template x-for="[key, label, icon] in sections" :key="key">
                                    <div class="bank-section rounded-xl p-3">
                                        <p class="font-bold text-gray-700 mb-1 flex items-center gap-1.5"><i class="fa-solid text-[10px] text-citilinkDarkGreen" :class="icon"></i><span x-text="label"></span></p>
                                        <p class="text-gray-600 whitespace-pre-line leading-relaxed" x-text="row[key] || '-'"></p>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </article>
                </template>

                <div x-show="filtered.length === 0" class="py-14 text-center text-gray-400 text-sm">
                    <span class="aa-icon aa-tone-slate mb-3"><i class="fa-solid fa-building-columns"></i></span>
                    <p class="max-w-xl mx-auto px-4" x-text="rows.length ? 'Tidak ada temuan yang cocok dengan filter.' : 'Bank Temuan masih kosong. Yang tampil di sini hanya dokumen dari SPT yang mencantumkan nama Anda. Temuan yang tercatat di Daftar Temuan Sementara otomatis masuk ke sini.'"></p>
                </div>
            </div>

            <x-table-pager label="temuan" />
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
                pager: window.amsPager(),
                levelClasses: @js($levelClasses),
                levelBars: @js($levelBars),
                levelDots: @js($levelDots),
                levelTones: @js($levelTones),
                sections: [['kondisi', 'Kondisi', 'fa-eye'], ['kriteria', 'Kriteria', 'fa-scale-balanced'], ['sebab', 'Sebab', 'fa-circle-question'], ['rekomendasi', 'Rekomendasi', 'fa-lightbulb']],

                get active() {
                    return !!(this.search || this.year || this.directorate || this.division || this.classification || this.risk || this.funding);
                },

                get filtered() {
                    const q = this.search.trim().toLowerCase();

                    return this.rows.filter(row =>
                        (!this.year || row.year === this.year) &&
                        (!this.directorate || row.directorate_ids.includes(this.directorate)) &&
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
