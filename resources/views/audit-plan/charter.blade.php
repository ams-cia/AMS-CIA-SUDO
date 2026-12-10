{{--
    Progress Audit (timeline Annual Audit). Data: App\Support\AuditPlanTimeline & PlanDocumentProgress; interaksi: resources/js/plan-charter.js;
    gaya: resources/css/plan-charter.css (.pc-*). Halaman ini hanya membaca — jadwal diubah lewat panel Annual Audit.
--}}
<x-app-layout>
    <x-slot name="header">Annual Audit</x-slot>

    <x-feature-banner
        badge="PKPT · PROGRESS AUDIT"
        icon="fa-solid fa-chart-gantt"
        title="Annual Audit"
        description="Timeline Annual Audit {{ $year ? 'tahun '.$year : 'semua tahun' }}: jadwal, keterlambatan, tim audit, serta progress Engagement, KKP, DTS, dan Laporan Audit. Klik tanda panah di kiri judul untuk melihat rinciannya."
    >
        <x-slot name="actions">
            <a href="{{ route('audit-plans.index', ['year' => $year ?? \App\Http\Controllers\AuditPlanController::ALL_YEARS]) }}" class="px-4 py-2.5 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-2 border border-white/20">
                <i class="fa-solid fa-table-list"></i> Tampilan Tabel
            </a>
            @can('manage-annual-audit')
                <a href="{{ route('audit-plans.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> New Annual Audit
                </a>
            @endcan
        </x-slot>
    </x-feature-banner>

    <div class="pc" x-data="auditPlanCharter(@js($timeline))" data-plan-charter @keydown.escape.window="hideTip()">
        {{-- Panel kiri: Tim & Group Divisi (klik untuk menyaring timeline) --}}
        <aside class="pc-panel" x-show="panelOpen">
            <div class="pc-panel-head">
                <div class="pc-tabs" role="tablist">
                    <button type="button" role="tab" @click="tab = 'team'" :aria-selected="tab === 'team'" :class="tab === 'team' && 'is-active'">Tim</button>
                    <button type="button" role="tab" @click="tab = 'area'" :aria-selected="tab === 'area'" :class="tab === 'area' && 'is-active'">Group Divisi</button>
                </div>
                <button type="button" class="pc-icon-btn" @click="panelOpen = false" title="Tutup panel" aria-label="Tutup panel"><i class="fa-solid fa-angles-left"></i></button>
            </div>
            <input type="search" class="pc-input" x-model="panelSearch" :placeholder="tab === 'team' ? 'Cari anggota tim...' : 'Cari Group Divisi...'" aria-label="Cari di panel">
            <div class="pc-list">
                <div x-show="tab === 'team'">
                    <template x-for="person in visibleTeam" :key="person.id">
                        <button type="button" class="pc-card" :class="member === person.id && 'is-active'" :aria-pressed="member === person.id" @click="toggleMember(person.id)" data-pc-member>
                            <span class="pc-avatar" :style="`background:${color(person.id)}`">
                                <span x-text="person.initials"></span>
                                <template x-if="person.photo"><img :src="person.photo" alt="" x-on:error="$el.remove()"></template>
                            </span>
                            <span class="pc-card-text">
                                <span class="pc-card-name" x-text="person.name" :title="person.name"></span>
                                <span class="pc-card-sub" x-text="person.count + ' audit'"></span>
                                <span class="pc-card-sub" x-text="person.roles" :title="person.roles"></span>
                            </span>
                            <span class="pc-alert" x-show="person.overdue" :title="person.overdue + ' audit terlambat'"><i class="fa-solid fa-circle-exclamation"></i> <span x-text="person.overdue"></span></span>
                        </button>
                    </template>
                    <p class="pc-none" x-show="!visibleTeam.length">Tidak ada anggota tim.</p>
                </div>
                <div x-show="tab === 'area'" x-cloak>
                    <template x-for="item in visibleAreas" :key="item.id">
                        <button type="button" class="pc-card" :class="area === item.id && 'is-active'" :aria-pressed="area === item.id" @click="toggleArea(item.id)" data-pc-area>
                            <span class="pc-avatar pc-avatar-sq" :style="`background:${color(item.id)}`"><i class="fa-solid fa-building"></i></span>
                            <span class="pc-card-text">
                                <span class="pc-card-name" x-text="item.name" :title="item.name"></span>
                                <span class="pc-card-sub" x-text="item.code + ' · ' + item.count + ' audit'"></span>
                            </span>
                            <span class="pc-alert" x-show="item.overdue" :title="item.overdue + ' audit terlambat'"><i class="fa-solid fa-circle-exclamation"></i> <span x-text="item.overdue"></span></span>
                        </button>
                    </template>
                    <p class="pc-none" x-show="!visibleAreas.length">Tidak ada Group Divisi.</p>
                </div>
            </div>
        </aside>

        <section class="pc-main">
            <div class="pc-toolbar">
                <button type="button" class="pc-icon-btn" x-show="!panelOpen" x-cloak @click="panelOpen = true" title="Buka panel Tim & Group Divisi" aria-label="Buka panel"><i class="fa-solid fa-angles-right"></i></button>
                <p class="pc-range" x-text="rangeLabel"></p>
                <input type="search" class="pc-input pc-search" x-model="search" placeholder="Cari Annual Audit..." aria-label="Cari Annual Audit">
                <form method="GET" action="{{ route('audit-plans.charter') }}">
                    <select name="year" class="pc-input pc-select" onchange="this.form.submit()" aria-label="Tahun Annual Audit">
                        <option value="{{ \App\Http\Controllers\AuditPlanController::ALL_YEARS }}" @selected($year === null)>Semua Tahun</option>
                        @foreach ($years as $option)
                            <option value="{{ $option }}" @selected($option === $year)>{{ $option }}</option>
                        @endforeach
                    </select>
                </form>
                <div class="pc-tools">
                    <label class="pc-toggle"><input type="checkbox" x-model="forecast"><span class="pc-toggle-track"></span> Tampilkan perkiraan</label>
                    <button type="button" class="pc-today-btn" @click="toggleAll()" :aria-pressed="allOpen" data-pc-all><i class="fa-solid" :class="allOpen ? 'fa-angles-up' : 'fa-angles-down'"></i> <span x-text="allOpen ? 'Tutup rincian' : 'Buka rincian'"></span></button>
                    <button type="button" class="pc-icon-btn" @click="zoomBy(-1)" :disabled="zoom === 0" title="Perkecil" aria-label="Perkecil"><i class="fa-solid fa-magnifying-glass-minus"></i></button>
                    <button type="button" class="pc-icon-btn" @click="zoomBy(1)" :disabled="zoom === scales.length - 1" title="Perbesar" aria-label="Perbesar"><i class="fa-solid fa-magnifying-glass-plus"></i></button>
                    <span class="pc-nav">
                        <button type="button" class="pc-icon-btn" @click="scrollByView(-1)" title="Geser ke kiri" aria-label="Geser ke kiri"><i class="fa-solid fa-chevron-left"></i></button>
                        <button type="button" class="pc-today-btn" @click="scrollToDay(todayDay)">Hari ini</button>
                        <button type="button" class="pc-icon-btn" @click="scrollByView(1)" title="Geser ke kanan" aria-label="Geser ke kanan"><i class="fa-solid fa-chevron-right"></i></button>
                    </span>
                </div>
            </div>

            <div class="pc-filters">
                <template x-for="chip in chips" :key="chip.key">
                    <button type="button" class="pc-chip" :class="state === chip.key && 'is-active'" :aria-pressed="state === chip.key" @click="setState(chip.key)" :data-pc-chip="chip.key">
                        <span class="pc-dot" :class="'pc-dot-' + chip.key.replace(' ', '-')"></span><span x-text="chip.label"></span> <b x-text="chip.count"></b>
                    </button>
                </template>
                <button type="button" class="pc-chip pc-reset" x-show="filtering" x-cloak @click="reset()"><i class="fa-solid fa-xmark"></i> Reset</button>
                <span class="pc-count" x-text="filtered.length + ' dari ' + rows.length + ' Annual Audit'"></span>
            </div>

            <div class="pc-scroll" x-ref="scroll" @scroll.passive="onScroll()" tabindex="0" aria-label="Timeline Annual Audit">
                <div class="pc-canvas" :style="`width:calc(var(--pc-left) + ${width}px)`">
                    <div class="pc-head">
                        <div class="pc-head-left">Annual Audit</div>
                        <div class="pc-head-time" :style="`width:${width}px`">
                            <template x-for="item in yearCells" :key="item.label"><span class="pc-year" :style="`left:${item.x}px;width:${item.w}px`"><span x-text="item.label"></span></span></template>
                            <template x-for="item in monthCells" :key="item.day"><span class="pc-month" :style="`left:${item.x}px;width:${item.w}px`" x-text="item.label"></span></template>
                            <span class="pc-today-flag" x-show="todayVisible" :style="`left:${x(todayDay)}px`">Hari ini</span>
                        </div>
                    </div>

                    <div class="pc-body">
                        <div class="pc-grid" aria-hidden="true" :style="`width:${width}px`">
                            <template x-for="item in monthCells" :key="item.day"><span class="pc-line" :class="item.first && 'is-year'" :style="`left:${item.x}px`"></span></template>
                            <span class="pc-today-line" x-show="todayVisible" :style="`left:${x(todayDay)}px`"></span>
                        </div>

                        <template x-for="group in groups" :key="group.year">
                            <div>
                                <div class="pc-row pc-group">
                                    <button type="button" class="pc-left" @click="toggleGroup(group.year)" :aria-expanded="!isClosed(group.year)" data-pc-group>
                                        <i class="fa-solid fa-chevron-down pc-caret" :class="isClosed(group.year) && 'is-closed'"></i>
                                        <span class="pc-group-name" x-text="'Annual Audit ' + group.year"></span>
                                        <span class="pc-group-count" x-text="group.rows.length"></span>
                                    </button>
                                    <div class="pc-track"><template x-if="group.start !== null"><span class="pc-summary" :style="span(group.start, group.end)"></span></template></div>
                                </div>

                                <template x-for="row in (isClosed(group.year) ? [] : group.rows)" :key="row.id">
                                    <div>
                                        <div class="pc-row" data-pc-row>
                                            <div class="pc-left">
                                                <button type="button" class="pc-expand" @click="toggleRow(row.id)" :aria-expanded="isOpen(row.id)" :aria-label="'Rincian ' + row.code">
                                                    <i class="fa-solid fa-chevron-right pc-caret" :class="isOpen(row.id) && 'is-open'"></i>
                                                </button>
                                                <a class="pc-info" :href="row.url" :title="row.code + ' — ' + row.title">
                                                    <span class="pc-title" x-text="row.title"></span>
                                                    <span class="pc-badge pc-badge-red" x-show="row.state === 'overdue'" x-text="'Terlambat ' + row.late + ' hari'"></span>
                                                    <span class="pc-badge pc-badge-red" x-show="row.state === 'done_late'" x-text="'Selesai terlambat ' + row.late + ' hari'"></span>
                                                    <span class="pc-badge pc-badge-yellow" x-show="row.state === 'trending' && forecast" x-text="'Perkiraan terlambat ' + row.late + ' hari'"></span>
                                                    <span class="pc-date" x-text="(row.period || 'Belum dijadwalkan') + (row.source === 'spt' ? ' (SPT)' : '')"></span>
                                                </a>
                                            </div>
                                            <div class="pc-track">
                                                <template x-if="row.s !== null">
                                                    <a class="pc-bar" :class="barClass(row)" :href="row.url" :style="span(row.s, row.e)" :aria-label="row.title + ', ' + row.period"
                                                        @mouseenter="showTip($event, row)" @mousemove="moveTip($event)" @mouseleave="hideTip()" @focus="showTip($event, row)" @blur="hideTip()">
                                                        <span class="pc-fill" :style="`width:${row.progress}%`"></span><span class="pc-bar-text" x-text="row.title"></span>
                                                    </a>
                                                </template>
                                                <template x-if="showLate(row)">
                                                    <span class="pc-bar pc-late" :class="row.state === 'trending' ? 'is-forecast' : 'is-overdue'" :style="span(row.e + 1, row.lateDay)"
                                                        @mouseenter="showTip($event, row)" @mousemove="moveTip($event)" @mouseleave="hideTip()"></span>
                                                </template>
                                            </div>
                                        </div>
                                        <template x-for="(child, index) in (isOpen(row.id) ? row.children : [])" :key="index">
                                            <div class="pc-row pc-child" :class="!child.label && child.progress === null && 'is-empty'" data-pc-child :data-pc-kind="child.type">
                                                <div class="pc-left">
                                                    {{-- Tautan hanya ada bila nama user tercantum di SPT-nya --}}
                                                    <a class="pc-info" :href="child.url || null" :title="childText(child)">
                                                        <span class="pc-title"><b x-text="child.kind"></b> <span x-text="child.label"></span></span>
                                                        <span class="pc-date" x-text="child.note || childPeriod(child) || 'Belum dijadwalkan'"></span>
                                                    </a>
                                                    <template x-if="child.progress !== null">
                                                        <button type="button" class="pc-pct" :class="child.progress === 100 && 'is-full'" @click="child.s !== null && scrollToDay(child.s)" :title="'Tampilkan batang ' + child.kind" x-text="child.progress + '%'"></button>
                                                    </template>
                                                </div>
                                                <div class="pc-track">
                                                    <template x-if="child.s !== null">
                                                        <span class="pc-bar pc-bar-child" :class="childClass(child)" :style="span(child.s, child.e, 10)" :title="childText(child)"><span class="pc-fill" x-show="child.progress !== null" :style="`width:${child.progress}%`"></span></span>
                                                    </template>
                                                    <template x-if="child.s !== null">
                                                        <span class="pc-bar-note" :style="`left:${x(child.s) + Math.max(10, (child.e - child.s + 1) * px)}px`" x-text="childPeriod(child)"></span>
                                                    </template>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </template>

                        <p class="pc-none pc-empty" x-show="!filtered.length" x-cloak x-text="rows.length ? 'Tidak ada Annual Audit yang cocok dengan saringan.' : 'Belum ada Annual Audit.'"></p>
                    </div>
                </div>
            </div>

            <div class="pc-legend">
                <span><i class="pc-key is-progress"></i> In Progress</span>
                <span><i class="pc-key is-planned"></i> Planned</span>
                <span><i class="pc-key is-done"></i> Completed</span>
                <span><i class="pc-key is-fill"></i> Progress</span>
                <span><i class="pc-key is-overdue"></i> Terlambat</span>
                <span><i class="pc-key is-forecast"></i> Perkiraan terlambat</span>
                <span><i class="pc-key is-from-spt"></i> Jadwal dari SPT</span>
                <span><i class="pc-key is-spt"></i> SPT</span>
                <span><i class="pc-key is-engagement"></i> Engagement</span>
                <span><i class="pc-key is-kkp"></i> KKP</span>
                <span><i class="pc-key is-dts"></i> DTS</span>
                <span><i class="pc-key is-lhp"></i> Laporan Audit</span>
                <span class="pc-legend-note">Perkiraan dihitung dari laju progress audit yang sedang berjalan.</span>
            </div>
        </section>

        {{-- Kartu keterangan saat batang disorot --}}
        <div class="pc-tip" x-show="tip" x-cloak :style="`left:${tipX}px;top:${tipY}px`" role="tooltip">
            <template x-if="tip">
                <div>
                    <p class="pc-tip-code" x-text="tip.code + ' · ' + tip.type"></p>
                    <p class="pc-tip-title" x-text="tip.title"></p>
                    <dl>
                        <dt>Group Divisi</dt><dd x-text="(tip.division || '-') + (tip.division_code ? ' (' + tip.division_code + ')' : '')"></dd>
                        <dt>Jadwal</dt><dd x-text="tip.period + (tip.source === 'spt' ? ' (dari SPT)' : '')"></dd>
                        <dt>Status</dt><dd x-text="tip.status + ' · Progress ' + tip.progress + '%'"></dd>
                        <dt>Prioritas</dt><dd x-text="tip.priority"></dd>
                        <dt>Ketua Tim</dt><dd x-text="tip.lead || '-'"></dd>
                        <dt>SPT</dt><dd x-text="tip.spt || 'Belum ada'"></dd>
                        <template x-for="child in tip.children.filter((item) => ['kkp', 'dts', 'lhp'].includes(item.type))" :key="child.type">
                            <div class="pc-tip-row"><dt x-text="child.kind"></dt><dd x-text="child.progress === null ? 'Belum dibuat' : child.progress + '%'"></dd></div>
                        </template>
                    </dl>
                    <p class="pc-tip-late" x-show="lateText(tip)" :class="tip.state === 'trending' && 'is-forecast'" x-text="lateText(tip)"></p>
                </div>
            </template>
        </div>
    </div>
</x-app-layout>
