// Progress Audit: timeline Annual Audit (resources/views/audit-plan/charter.blade.php): timeline, saringan, zoom, dan kartu keterangan.
// Data dari App\Support\AuditPlanTimeline. Tanggal dihitung sebagai nomor hari (UTC) agar tidak bergeser karena zona waktu.
const DAY = 86400000;
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];
const COLORS = ['#0f766e', '#1d4ed8', '#7e22ce', '#b45309', '#be123c', '#4d7c0f', '#0e7490', '#6d28d9', '#a16207', '#334155'];

const toDay = (iso) => {
    if (!iso) return null;
    const [y, m, d] = iso.split('-').map(Number);
    return Date.UTC(y, m - 1, d) / DAY;
};
const monthStart = (day, add = 0) => {
    const date = new Date(day * DAY);
    return Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + add, 1) / DAY;
};
const monthLabel = (day) => {
    const date = new Date(day * DAY);
    return MONTHS[date.getUTCMonth()] + ' ' + date.getUTCFullYear();
};

window.auditPlanCharter = (data) => ({
    rows: data.rows.map((row) => ({
        ...row,
        s: toDay(row.start),
        e: toDay(row.end),
        lateDay: toDay(row.late_until),
        children: row.children.map((child) => ({ ...child, s: toDay(child.start), e: toDay(child.end) })),
    })),
    team: data.team,
    areas: data.areas,
    todayDay: toDay(data.today),
    // Piksel per hari untuk tiap tingkat zoom
    scales: [0.9, 1.5, 2.4, 3.6, 5.5],
    zoom: 2,
    panelOpen: window.matchMedia('(min-width: 1024px)').matches,
    tab: 'team',
    panelSearch: '',
    search: '',
    state: 'all',
    member: null,
    area: null,
    forecast: true,
    closed: [],
    opened: [],
    tip: null,
    tipX: 0,
    tipY: 0,
    viewFrom: 0,
    viewTo: 0,

    init() {
        this.$watch('tab', () => { this.panelSearch = ''; });
        this.$watch('panelOpen', () => this.$nextTick(() => this.onScroll()));
        // Rentang waktu berubah bila perkiraan disembunyikan: hari yang sedang dilihat dipertahankan
        this.$watch('forecast', () => { const day = this.viewFrom; this.$nextTick(() => { this.$refs.scroll.scrollLeft = this.x(day); this.onScroll(); }); });
        this.$nextTick(() => {
            // Awal: jadwal paling awal pada tahun terbaru yang ditampilkan
            const dated = this.rows.filter((row) => row.s !== null);
            const year = Math.max(...dated.map((row) => row.year));
            const starts = dated.filter((row) => row.year === year).map((row) => row.s);
            if (starts.length) this.$refs.scroll.scrollLeft = this.x(monthStart(Math.min(...starts)));
            this.onScroll();
        });
    },

    /* ---- Skala waktu: rentang dari seluruh baris, tidak melompat saat disaring ---- */
    get px() { return this.scales[this.zoom]; },
    get bounds() {
        const days = this.rows
            .flatMap((row) => [row.s, row.e, this.showLate(row) ? row.lateDay : null, ...row.children.flatMap((child) => [child.s, child.e])])
            .filter((day) => day !== null);
        if (!days.length) days.push(this.todayDay);
        return { from: monthStart(Math.min(...days)), to: monthStart(Math.max(...days), 2) };
    },
    get width() { return Math.round((this.bounds.to - this.bounds.from) * this.px); },
    x(day) { return (day - this.bounds.from) * this.px; },
    span(from, to, min = 3) { return `left:${this.x(from)}px;width:${Math.max(min, (to - from + 1) * this.px)}px`; },
    get todayVisible() { return this.todayDay >= this.bounds.from && this.todayDay <= this.bounds.to; },
    get monthCells() {
        const cells = [];
        const { from, to } = this.bounds;
        for (let day = from; day < to; day = monthStart(day, 1)) {
            const month = new Date(day * DAY).getUTCMonth();
            cells.push({ day, x: this.x(day), w: (monthStart(day, 1) - day) * this.px, label: MONTHS[month], first: month === 0 });
        }
        return cells;
    },
    get yearCells() {
        const cells = [];
        const { from, to } = this.bounds;
        for (let day = from; day < to;) {
            const year = new Date(day * DAY).getUTCFullYear();
            const next = Math.min(to, Date.UTC(year + 1, 0, 1) / DAY);
            cells.push({ x: this.x(day), w: (next - day) * this.px, label: String(year) });
            day = next;
        }
        return cells;
    },
    get rangeLabel() { return this.viewTo > this.viewFrom ? monthLabel(this.viewFrom) + ' – ' + monthLabel(this.viewTo) : ''; },
    showLate(row) { return row.lateDay !== null && (row.state !== 'trending' || this.forecast); },

    /* ---- Saringan ---- */
    get base() {
        const words = this.search.trim().toLowerCase().split(/\s+/).filter(Boolean);
        return this.rows.filter((row) => (this.member === null || row.members.includes(this.member))
            && (this.area === null || row.division_id === this.area)
            && words.every((word) => [row.code, row.title, row.division, row.division_code, row.spt, row.lead]
                .some((value) => (value || '').toLowerCase().includes(word))));
    },
    inState(row, key) {
        if (key === 'all') return true;
        if (key === 'overdue' || key === 'trending') return row.state === key;
        return row.status === key;
    },
    get chips() {
        return [['all', 'Semua'], ['In Progress', 'In Progress'], ['Planned', 'Planned'], ['Completed', 'Completed'], ['overdue', 'Terlambat'], ['trending', 'Perkiraan terlambat']]
            .map(([key, label]) => ({ key, label, count: this.base.filter((row) => this.inState(row, key)).length }));
    },
    get filtered() { return this.base.filter((row) => this.inState(row, this.state)); },
    get filtering() { return this.member !== null || this.area !== null || this.state !== 'all' || this.search.trim() !== ''; },
    setState(key) { this.state = key; this.revealFirst(); },
    toggleMember(id) { this.member = this.member === id ? null : id; this.revealFirst(); },
    toggleArea(id) { this.area = this.area === id ? null : id; this.revealFirst(); },
    reset() { this.member = null; this.area = null; this.state = 'all'; this.search = ''; },
    // Kelompok per tahun (terbaru di atas); dalam kelompok urut tanggal mulai, yang belum dijadwalkan paling bawah
    get groups() {
        const start = (row) => (row.s === null ? Number.MAX_SAFE_INTEGER : row.s);
        const years = [...new Set(this.filtered.map((row) => row.year))].sort((a, b) => b - a);
        return years.map((year) => {
            const rows = this.filtered.filter((row) => row.year === year).sort((a, b) => start(a) - start(b) || a.code.localeCompare(b.code));
            const dated = rows.filter((row) => row.s !== null);
            return {
                year,
                rows,
                start: dated.length ? Math.min(...dated.map((row) => row.s)) : null,
                end: dated.length ? Math.max(...dated.map((row) => row.e)) : null,
            };
        });
    },
    matches(values) {
        const q = this.panelSearch.trim().toLowerCase();
        return !q || values.some((value) => (value || '').toLowerCase().includes(q));
    },
    get visibleTeam() { return this.team.filter((person) => this.matches([person.name, person.roles])); },
    get visibleAreas() { return this.areas.filter((item) => this.matches([item.name, item.code])); },

    /* ---- Buka / tutup ---- */
    isClosed(year) { return this.closed.includes(year); },
    toggleGroup(year) { this.closed = this.isClosed(year) ? this.closed.filter((y) => y !== year) : [...this.closed, year]; },
    isOpen(id) { return this.opened.includes(id); },
    toggleRow(id) { this.opened = this.isOpen(id) ? this.opened.filter((i) => i !== id) : [...this.opened, id]; },

    get allOpen() { return this.filtered.length > 0 && this.filtered.every((row) => this.isOpen(row.id)); },
    toggleAll() {
        const ids = this.filtered.map((row) => row.id);
        this.opened = this.allOpen ? this.opened.filter((id) => !ids.includes(id)) : [...new Set([...this.opened, ...ids])];
    },

    /* ---- Geser & zoom (titik tengah layar dipertahankan) ---- */
    viewWidth() {
        const el = this.$refs.scroll;
        return Math.max(0, el.clientWidth - (el.querySelector('.pc-head-left')?.offsetWidth || 0));
    },
    onScroll() {
        const { from, to } = this.bounds;
        const left = this.$refs.scroll.scrollLeft;
        this.viewFrom = Math.min(to - 1, from + Math.floor(left / this.px));
        this.viewTo = Math.min(to - 1, from + Math.floor((left + this.viewWidth()) / this.px));
        this.hideTip();
    },
    scrollByView(direction) { this.glideTo(this.$refs.scroll.scrollLeft + direction * this.viewWidth() * 0.75); },
    scrollToDay(day) { this.glideTo(this.x(day) - this.viewWidth() / 2); },
    // Geser halus; label rentang diperbarui setelah selesai tanpa bergantung pada event scroll
    glideTo(left) {
        this.$refs.scroll.scrollTo({ left: Math.max(0, left), behavior: 'smooth' });
        [50, 400, 900].forEach((delay) => setTimeout(() => this.onScroll(), delay));
    },
    zoomBy(step) {
        const el = this.$refs.scroll;
        const center = this.bounds.from + (el.scrollLeft + this.viewWidth() / 2) / this.px;
        this.zoom = Math.max(0, Math.min(this.scales.length - 1, this.zoom + step));
        this.$nextTick(() => {
            el.scrollLeft = Math.max(0, this.x(center) - this.viewWidth() / 2);
            this.onScroll();
        });
    },
    // Setelah menyaring: geser ke batang pertama bila tidak ada batang yang terlihat di layar
    revealFirst() {
        this.$nextTick(() => {
            const dated = this.filtered.filter((row) => row.s !== null);
            const visible = (row) => row.s <= this.viewTo && (this.showLate(row) ? row.lateDay : row.e) >= this.viewFrom;
            if (!dated.length || dated.some(visible)) return;
            this.scrollToDay([...dated].sort((a, b) => b.year - a.year || a.s - b.s)[0].s);
        });
    },

    /* ---- Tampilan ---- */
    color(id) { return COLORS[id % COLORS.length]; },
    barClass(row) {
        const status = { 'In Progress': 'is-progress', Completed: 'is-done' }[row.status] || 'is-planned';
        return status + (row.source === 'spt' ? ' is-from-spt' : '');
    },
    childClass(child) {
        return `is-${child.type}` + (child.progress !== null ? ' is-rated' : '') + (child.ongoing ? ' is-ongoing' : '');
    },
    // Dokumen yang belum selesai: batangnya sampai hari ini
    childPeriod(child) { return child.period && child.ongoing ? child.period.split(' – ')[0] + ' – sekarang' : child.period; },
    childText(child) {
        return [child.kind + (child.label ? ' ' + child.label : ''), child.progress === null ? null : child.progress + '%', child.note, this.childPeriod(child)]
            .filter(Boolean).join(' · ');
    },
    lateText(row) {
        return {
            overdue: `Terlambat ${row.late} hari dari tanggal selesai`,
            done_late: `Selesai terlambat ${row.late} hari`,
            trending: `Perkiraan terlambat ${row.late} hari bila laju progress tetap`,
        }[row.state] || '';
    },
    showTip(event, row) {
        this.tip = row;
        this.moveTip(event);
    },
    moveTip(event) {
        // Fokus lewat keyboard tidak punya posisi kursor: pakai posisi batang
        const box = event.currentTarget.getBoundingClientRect();
        const x = event.clientX ?? Math.max(box.left, 0);
        const y = event.clientY ?? box.bottom;
        this.tipX = Math.max(8, Math.min(x + 14, window.innerWidth - 316));
        this.tipY = y + 310 > window.innerHeight ? Math.max(8, y - 304) : y + 16;
    },
    hideTip() { this.tip = null; },
});
