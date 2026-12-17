<?php

namespace App\Support;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\AuditProcedure;
use App\Models\Exsum;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Recommendation;
use App\Models\RiskAssessment;
use App\Models\RiskLevel;
use App\Models\Spt;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperSection;
use App\Support\Risk\RiskStatistics;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Tampilan grafik (Reports → tombol "Grafik") dan Flowchart Alur Audit (Reports → tombol "Flowchart").
 * Data diambil dari query yang sama dengan laporan tabel (AuditReportBuilder) sehingga angkanya selalu sama.
 *
 * Panel grafik: ['id', 'title', 'subtitle', 'kind' => bar|hbar|segment|meter|heatmap, 'labels', 'series' => [[name, data, color]],
 *   'colors' (warna per batang, satu seri), 'stacked', 'unit', 'max', 'wide', 'note'].
 * Kunci warna (resources/js/report-charts.js): slot1–3 (kategori), closed / progress / open / overdue (status),
 * sev1–4 (Extreme → Low, satu hue berurutan), other (abu-abu), atau warna hex Risk Level.
 */
class AuditReportVisuals extends AuditReportBuilder
{
    /** Status tindak lanjut / pelaksanaan → kunci warna. Urutan tumpukan sudah lolos uji buta warna (terang & gelap). */
    /** Nama warna Risk Level (Tailwind) → hex. */
    private const RISK_HEX = ['red' => '#dc2626', 'orange' => '#f97316', 'amber' => '#fbbf24', 'yellow' => '#facc15', 'green' => '#16a34a', 'emerald' => '#059669', 'blue' => '#2563eb', 'gray' => '#9ca3af'];

    private const FOLLOW_UP = ['Closed' => 'closed', 'In Progress' => 'progress', 'Open' => 'open', 'Overdue' => 'overdue'];

    private const SEVERITY = ['CRITICAL' => 'sev1', 'HIGH' => 'sev2', 'MEDIUM' => 'sev3', 'LOW' => 'sev4'];

    /** Seri tumpukan Risk Rating temuan: nilai severity => [nama, kunci warna]. */
    private const SEVERITY_SERIES = ['CRITICAL' => ['Extreme', 'sev1'], 'HIGH' => ['High', 'sev2'], 'MEDIUM' => ['Medium', 'sev3'], 'LOW' => ['Low', 'sev4']];

    /** Batas kategori sebelum sisanya digabung menjadi "Lainnya". */
    private const TOP = 8;

    public function charts(string $key): array
    {
        $report = $this->build($key);
        $method = lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $key)))).'Charts';

        return ['summary' => $report['summary'], 'charts' => array_values(array_filter($this->{$method}()))];
    }

    /* ------------------------------------------------------------------ Grafik per laporan */

    private function annualPlanCharts(): array
    {
        $plans = $this->plans();
        $types = collect(AuditPlan::TYPES)->keys()->mapWithKeys(fn ($type) => [$type => $plans->where('type', $type)->count()]);
        $buckets = ['0%' => [0, 0], '1–25%' => [1, 25], '26–50%' => [26, 50], '51–75%' => [51, 75], '76–99%' => [76, 99], '100%' => [100, 100]];

        return [
            $this->statusStack('plan-status-division', 'Status Annual Audit per Group Divisi', 'Jumlah audit per Group Divisi, dibagi menurut status pelaksanaan.',
                $plans, fn ($p) => $p->division?->name ?? 'Tanpa Group Divisi', ['Completed' => 'closed', 'In Progress' => 'progress', 'Planned' => 'open'], fn ($p) => $p->status, true),
            $this->bars('plan-type', 'Annual Audit per Tipe Audit', 'PKPT, Desk Audit, dan Special Audit tahun '.$this->year.'.', $types->all()),
            $this->bars('plan-priority', 'Annual Audit per Prioritas', 'Prioritas (Critical → Low) dari penilaian risiko.',
                collect(AuditPlan::PRIORITIES)->mapWithKeys(fn ($label, $level) => [$label => $plans->where('risk_level', $level)->count()])->all(), array_values(self::SEVERITY)),
            $this->bars('plan-progress', 'Sebaran Progres Keseluruhan', 'Banyaknya Annual Audit pada tiap rentang progres.',
                collect($buckets)->map(fn ($range) => $plans->filter(fn ($p) => $p->display_progress >= $range[0] && $p->display_progress <= $range[1])->count())->all()),
        ];
    }

    private function progressCharts(): array
    {
        $engagements = $this->engagements();
        $procedures = $engagements->flatMap->procedures;

        return [
            $this->stagePanel('engagement-stage', $engagements),
            $this->segment('engagement-status', 'Status Engagement', 'Komposisi status seluruh engagement.',
                ['Closed' => $engagements->where('status', 'Closed')->count(), 'In Progress' => $engagements->where('status', 'In Progress')->count(), 'Planned' => $engagements->where('status', 'Planned')->count()],
                ['closed', 'progress', 'open']),
            $this->ranked('engagement-completion', 'Penyelesaian per Engagement', 'Persentase penyelesaian, '.self::TOP.' engagement tertinggi (selengkapnya di Tabel Laporan).',
                $engagements->sortByDesc('progress')->take(self::TOP)->mapWithKeys(fn ($e) => [$e->engagement_code => (int) $e->progress])->all(), unit: '%', max: 100),
            $this->bars('procedure-status', 'Status Audit Program (Prosedur)', 'Prosedur Audit Program seluruh engagement menurut status.',
                collect(AuditProcedure::STATUSES)->mapWithKeys(fn ($label, $status) => [$label => $procedures->where('status', $status)->count()])->all()),
        ];
    }

    private function findingsCharts(): array
    {
        $findings = $this->visibleFindings()->get();

        return $this->findingPanels($findings, 'Temuan');
    }

    private function highRiskCharts(): array
    {
        $findings = $this->visibleFindings()->whereIn('severity', ['CRITICAL', 'HIGH'])->get();

        return [
            $this->stack('high-risk-division', 'Temuan Extreme & High per Group Divisi', 'Group Divisi dengan temuan risiko tinggi terbanyak.',
                $findings, fn ($f) => $f->department?->name ?? 'Tanpa Group Divisi', ['CRITICAL' => ['Extreme', 'sev1'], 'HIGH' => ['High', 'sev2']], fn ($f) => $f->severity, true),
            $this->segment('high-risk-status', 'Status Tindak Lanjut Temuan Risiko Tinggi', 'Berapa banyak yang sudah Closed, masih berjalan, belum ditindaklanjuti, atau terlambat.',
                $this->followUpCounts($findings, fn ($f) => $f->follow_up_status), array_values(self::FOLLOW_UP)),
            $this->stack('high-risk-classification', 'Klasifikasi Temuan Risiko Tinggi', 'Compliance, Process, Technology, People — Extreme dan High.',
                $findings, fn ($f) => $this->classificationOf($f), ['CRITICAL' => ['Extreme', 'sev1'], 'HIGH' => ['High', 'sev2']], fn ($f) => $f->severity, false, $this->classificationOrder($findings)),
        ];
    }

    private function overdueCharts(): array
    {
        $findings = $this->visibleFindings()->get()->filter(fn ($f) => $f->follow_up_status === 'Overdue')->values();
        $recommendations = $this->recommendations()->filter->isOverdue()->values();
        $buckets = ['1–30 hari' => [1, 30], '31–60 hari' => [31, 60], '61–90 hari' => [61, 90], '91–180 hari' => [91, 180], '> 180 hari' => [181, PHP_INT_MAX]];
        $late = fn ($date) => $date ? (int) $date->diffInDays(today()) : 0;
        $bucketCounts = fn (Collection $items, callable $date) => collect($buckets)->map(fn ($range) => $items->filter(fn ($item) => ($days = $late($date($item))) >= $range[0] && $days <= $range[1])->count())->values()->all();

        return [
            [
                'id' => 'overdue-aging', 'title' => 'Lama Keterlambatan', 'subtitle' => 'Jumlah hari melewati target waktu: temuan dan rekomendasi (action plan).',
                'kind' => 'bar', 'labels' => array_keys($buckets), 'wide' => true,
                'series' => [
                    ['name' => 'Temuan', 'data' => $bucketCounts($findings, fn ($f) => $f->target_selesai), 'color' => 'slot1'],
                    ['name' => 'Rekomendasi', 'data' => $bucketCounts($recommendations, fn ($r) => $r->target_date), 'color' => 'slot2'],
                ],
            ],
            $this->ranked('overdue-division', 'Rekomendasi Overdue per Group Divisi', 'Group Divisi dengan action plan terlambat terbanyak.',
                $recommendations->countBy(fn ($r) => $r->finding?->department?->name ?? 'Tanpa Group Divisi')->sortDesc()->all()),
            $this->bars('overdue-priority', 'Rekomendasi Overdue per Prioritas', 'Prioritas action plan yang terlambat (Extreme → Low).',
                collect(Recommendation::LEVELS)->mapWithKeys(fn ($level) => [$level => $recommendations->where('priority', $level)->count()])->all(), array_values(self::SEVERITY)),
        ];
    }

    private function followUpCharts(): array
    {
        $recommendations = $this->recommendations();
        $counts = $this->followUpCounts($recommendations, fn ($r) => $r->display_status);
        $total = array_sum($counts);
        $months = collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => Carbon::create($this->year, $m, 1)->locale('id')->translatedFormat('M')]);

        return [
            [
                'id' => 'follow-up-rate', 'title' => 'Implementation Rate', 'subtitle' => 'Rekomendasi Closed (selesai & terverifikasi) dibanding seluruh rekomendasi.',
                'kind' => 'meter', 'value' => $total ? round($counts['Closed'] / $total * 100) : 0, 'unit' => '%',
                'labels' => array_keys($counts), 'series' => [['name' => 'Rekomendasi', 'data' => array_values($counts)]], 'colors' => array_values(self::FOLLOW_UP),
                'note' => "{$counts['Closed']} dari {$total} rekomendasi sudah Closed.",
            ],
            $this->statusStack('follow-up-risk', 'Status Rekomendasi per Tingkat Risiko', 'Apakah rekomendasi berisiko tinggi sudah ditindaklanjuti.',
                $recommendations, fn ($r) => $r->risk_level ?: 'Tanpa Risk Level', self::FOLLOW_UP, fn ($r) => $r->display_status, true, Recommendation::LEVELS),
            $this->statusStack('follow-up-division', 'Status Rekomendasi per Group Divisi', 'Status action plan tiap Group Divisi.',
                $recommendations, fn ($r) => $r->finding?->department?->name ?? 'Tanpa Group Divisi', self::FOLLOW_UP, fn ($r) => $r->display_status, true),
            $this->statusStack('follow-up-month', 'Target Penyelesaian per Bulan ('.$this->year.')', 'Rekomendasi menurut bulan target, dibagi menurut status saat ini.',
                $recommendations->filter(fn ($r) => $r->target_date?->year === $this->year), fn ($r) => $months[$r->target_date->month], self::FOLLOW_UP, fn ($r) => $r->display_status, false, $months->values()->all()),
        ];
    }

    private function riskCharts(): array
    {
        $risks = $this->risks();
        // Kolom risk_levels.color berisi nama warna Tailwind (red, orange, amber, green) → hex untuk grafik
        $levels = collect(RiskLevel::map())->map(fn ($meta) => ['color' => self::RISK_HEX[$meta['color']] ?? (str_starts_with((string) $meta['color'], '#') ? $meta['color'] : '#9ca3af')] + $meta)->all();
        $ranking = collect(RiskStatistics::ranking($risks))->take(self::TOP);

        return [
            $this->heatmap($risks, $levels),
            $this->bars('risk-level', 'Risiko per Level', 'Jumlah risiko pada tiap level (warna mengikuti Risk Level).',
                RiskStatistics::levelCounts($risks), array_column($levels, 'color')),
            $ranking->isEmpty() ? null : [
                'id' => 'risk-division', 'title' => 'Ranking Group Divisi (Total Skor)', 'subtitle' => 'Jumlah risiko per level pada '.self::TOP.' Group Divisi dengan total skor tertinggi.',
                'kind' => 'hbar', 'stacked' => true, 'labels' => $ranking->pluck('name')->all(),
                'series' => collect($levels)->map(fn ($meta, $level) => ['name' => $level, 'data' => $ranking->map(fn ($row) => $row['levels'][$level] ?? 0)->all(), 'color' => $meta['color']])->values()->all(),
            ],
            $this->bars('risk-control', 'Efektivitas Kontrol', 'Penilaian efektivitas kontrol atas risiko.',
                collect(RiskAssessment::CONTROL_EFFECTIVENESS)->keys()->mapWithKeys(fn ($c) => [$c => $risks->where('control_effectiveness', $c)->count()])->all()),
        ];
    }

    private function exsumCharts(): array
    {
        $items = $this->exsums()->flatMap(fn ($exsum) => $exsum->items->map(fn ($item) => ['division' => static::exsumDivision($item, $exsum), 'rating' => $item->rating]));
        $series = ['High' => ['High', 'sev1'], 'Moderate' => ['Moderate', 'sev3'], 'Low' => ['Low', 'sev4']];

        return [
            $this->bars('exsum-rating', 'Temuan per Rating EXSUM', 'High, Moderate, Low (rating Penanggungjawab di EXSUM).',
                collect(Exsum::RATINGS)->mapWithKeys(fn ($rating) => [$rating => $items->where('rating', $rating)->count()])->all(), ['sev1', 'sev3', 'sev4']),
            $items->isEmpty() ? null : $this->stack('exsum-division', 'Rating Temuan per Group Divisi', 'Parameter audit universe: Group Divisi dengan temuan High terbanyak.',
                $items, fn ($row) => $row['division'], $series, fn ($row) => $row['rating'], true),
        ];
    }

    private function summaryCharts(): array
    {
        $plans = $this->plans();
        $engagements = $this->engagements();
        $findings = $this->findingQuery()->get();
        $recommendations = $this->recommendations();
        $counts = $this->followUpCounts($recommendations, fn ($r) => $r->display_status);
        $total = array_sum($counts);

        return [
            $this->segment('summary-plan', 'Pelaksanaan Rencana Audit', 'Status seluruh Annual Audit tahun '.$this->year.'.',
                ['Completed' => $plans->where('status', 'Completed')->count(), 'In Progress' => $plans->where('status', 'In Progress')->count(), 'Planned' => $plans->where('status', 'Planned')->count()],
                ['closed', 'progress', 'open']),
            [
                'id' => 'summary-rate', 'title' => 'Implementation Rate Rekomendasi', 'subtitle' => 'Rekomendasi Closed dibanding seluruh rekomendasi.',
                'kind' => 'meter', 'value' => $total ? round($counts['Closed'] / $total * 100) : 0, 'unit' => '%',
                'labels' => array_keys($counts), 'series' => [['name' => 'Rekomendasi', 'data' => array_values($counts)]], 'colors' => array_values(self::FOLLOW_UP),
                'note' => "{$counts['Closed']} dari {$total} rekomendasi sudah Closed.",
            ],
            $this->stagePanel('summary-stage', $engagements),
            ...$this->findingPanels($findings, 'Temuan', ['finding-division', 'finding-status', 'finding-classification']),
        ];
    }

    /* ------------------------------------------------------------------ Panel temuan (dipakai bersama) */

    private function findingPanels(Collection $findings, string $noun, ?array $only = null): array
    {
        $panels = [
            'finding-severity' => $this->bars('finding-severity', "{$noun} per Tingkat Risiko", 'Extreme, High, Medium, Low.',
                collect(Finding::SEVERITIES)->mapWithKeys(fn ($label, $severity) => [$label => $findings->where('severity', $severity)->count()])->all(), array_values(self::SEVERITY)),
            'finding-status' => $this->statusStack('finding-status', 'Status Tindak Lanjut per Tingkat Risiko', 'Status tindak lanjut temuan pada tiap tingkat risiko.',
                $findings, fn ($f) => Finding::SEVERITIES[$f->severity] ?? 'Tanpa Risk Level', self::FOLLOW_UP, fn ($f) => $f->follow_up_status, true, array_values(Finding::SEVERITIES)),
            'finding-division' => $this->ranked('finding-division', "{$noun} per Group Divisi", 'Group Divisi dengan temuan terbanyak.',
                $findings->countBy(fn ($f) => $f->department?->name ?? 'Tanpa Group Divisi')->sortDesc()->all()),
            // Klasifikasi Temuan (template DTS: Compliance / Process / Technology / People) dipecah per Risk Rating & status tindak lanjut
            'finding-classification' => $this->stack('finding-classification', "{$noun} per Klasifikasi & Tingkat Risiko", 'Compliance, Process, Technology, People — dipecah menurut Risk Rating (Extreme → Low).',
                $findings, fn ($f) => $this->classificationOf($f), self::SEVERITY_SERIES, fn ($f) => $f->severity, false, $this->classificationOrder($findings)),
            'finding-classification-status' => $this->statusStack('finding-classification-status', 'Status Tindak Lanjut per Klasifikasi', 'Closed, In Progress, Open, Overdue pada tiap Klasifikasi Temuan.',
                $findings, fn ($f) => $this->classificationOf($f), self::FOLLOW_UP, fn ($f) => $f->follow_up_status, false, $this->classificationOrder($findings)),
            'finding-stage' => $this->bars('finding-stage', 'Tahapan Dokumen DTS', 'Draft DTS → DTS (Ketua Tim) → Persetujuan (Penyelia); Ditolak terpisah.',
                collect([...Finding::STEP_STAGES, 'Ditolak'])->mapWithKeys(fn ($stage) => [$stage => $findings->where('dts_stage', $stage)->count()])->all()),
        ];

        return array_values($only ? array_intersect_key($panels, array_flip($only)) : $panels);
    }

    /* ------------------------------------------------------------------ Pembentuk panel */

    /**
     * Posisi engagement per tahap aktif (current_stage). Angkanya sama dengan "engagement di tahap ini" pada Flowchart;
     * SPT disetujui yang belum dibuatkan engagement disebut di catatan (belum punya tahap, jadi tidak masuk batang).
     */
    private function stagePanel(string $id, Collection $engagements): array
    {
        $panel = $this->bars($id, 'Posisi Engagement per Tahap', 'Jumlah engagement menurut tahap aktifnya, sama dengan angka "engagement di tahap ini" pada Flowchart Alur Audit.',
            collect(AuditEngagement::stageOptions())->mapWithKeys(fn ($stage) => [AuditEngagement::stageMeta($stage)['short'] => $engagements->where('current_stage', $stage)->count()])->all(), wide: true);
        $orphans = $this->approvedSptsWithoutEngagement()->count();
        if ($orphans > 0) {
            $panel['note'] = "{$orphans} SPT sudah disetujui tetapi belum dibuatkan engagement, sehingga belum tampil di grafik ini.";
        }

        return $panel;
    }

    /** SPT APPROVED dari Annual Audit tahun / Group Divisi terpilih yang belum punya engagement. */
    private function approvedSptsWithoutEngagement(): Collection
    {
        return Spt::whereIn('audit_plan_id', $this->plans()->pluck('id'))->where('status', 'APPROVED')
            ->whereNotIn('id', AuditEngagement::whereNotNull('spt_id')->select('spt_id'))->get();
    }

    /** Batang tegak satu seri. $colors: warna per batang (kategori berurutan), selain itu satu warna (slot1). */
    private function bars(string $id, string $title, string $subtitle, array $counts, ?array $colors = null, bool $wide = false): array
    {
        return [
            'id' => $id, 'title' => $title, 'subtitle' => $subtitle, 'kind' => 'bar', 'wide' => $wide,
            'labels' => array_map('strval', array_keys($counts)), 'series' => [['name' => 'Jumlah', 'data' => array_values($counts), 'color' => 'slot1']],
            'colors' => $colors,
        ];
    }

    /** Batang mendatar terurut (ranking); kategori di luar TOP digabung "Lainnya". */
    private function ranked(string $id, string $title, string $subtitle, array $counts, string $unit = '', ?int $max = null): array
    {
        // Persentase tidak dijumlahkan menjadi "Lainnya"
        $counts = $unit === '%' ? $counts : $this->foldOther($counts);

        return [
            'id' => $id, 'title' => $title, 'subtitle' => $subtitle, 'kind' => 'hbar', 'unit' => $unit, 'max' => $max,
            'labels' => array_map('strval', array_keys($counts)), 'series' => [['name' => $unit === '%' ? 'Penyelesaian' : 'Jumlah', 'data' => array_values($counts), 'color' => 'slot1']],
        ];
    }

    /** Satu batang 100% bersegmen (komposisi ≤ 6 bagian) dengan label langsung. */
    private function segment(string $id, string $title, string $subtitle, array $counts, array $colors): array
    {
        return [
            'id' => $id, 'title' => $title, 'subtitle' => $subtitle, 'kind' => 'segment',
            'labels' => array_keys($counts), 'series' => [['name' => 'Jumlah', 'data' => array_values($counts)]], 'colors' => $colors,
        ];
    }

    /** Tumpukan status per kelompok (warna mengikuti status, bukan urutan). */
    private function statusStack(string $id, string $title, string $subtitle, Collection $items, callable $group, array $statuses, callable $status, bool $horizontal, ?array $order = null): array
    {
        return $this->stack($id, $title, $subtitle, $items, $group, collect($statuses)->mapWithKeys(fn ($color, $name) => [$name => [$name, $color]])->all(), $status, $horizontal, $order);
    }

    /** @param  array<string, array{0:string,1:string}>  $series  nilai => [nama seri, kunci warna] */
    private function stack(string $id, string $title, string $subtitle, Collection $items, callable $group, array $series, callable $value, bool $horizontal, ?array $order = null): array
    {
        $groups = $items->groupBy($group);
        if ($order) {
            $labels = collect($order)->filter(fn ($label) => $groups->has($label) || ! $horizontal)->values();
        } else {
            // Kelompok terbanyak lebih dulu; sisanya digabung "Lainnya"
            $labels = $groups->map->count()->sortDesc()->keys();
            if ($labels->count() > self::TOP) {
                $rest = $labels->slice(self::TOP - 1);
                $groups['Lainnya'] = $rest->flatMap(fn ($label) => $groups[$label]);
                $labels = $labels->take(self::TOP - 1)->push('Lainnya');
            }
        }

        return [
            'id' => $id, 'title' => $title, 'subtitle' => $subtitle, 'kind' => $horizontal ? 'hbar' : 'bar', 'stacked' => true, 'wide' => ! $horizontal || $labels->count() > 4,
            'labels' => $labels->map(fn ($l) => (string) $l)->all(),
            'series' => collect($series)->map(fn ($meta, $key) => [
                'name' => $meta[0], 'color' => $meta[1],
                'data' => $labels->map(fn ($label) => ($groups[$label] ?? collect())->filter(fn ($item) => (string) $value($item) === (string) $key)->count())->all(),
            ])->values()->all(),
        ];
    }

    /** Matriks Likelihood × Impact: jumlah risiko per sel, warna sel mengikuti Risk Level skornya. */
    private function heatmap(Collection $risks, array $levels): array
    {
        $cells = [];
        foreach (range(5, 1) as $likelihood) {
            foreach (range(1, 5) as $impact) {
                $score = $likelihood * $impact;
                $level = RiskLevel::nameForScore($score);
                $cells[] = [
                    'likelihood' => $likelihood, 'impact' => $impact, 'score' => $score, 'level' => $level, 'color' => $levels[$level]['color'] ?? '#9ca3af',
                    'count' => $risks->where('likelihood', $likelihood)->where('impact', $impact)->count(),
                ];
            }
        }

        return [
            'id' => 'risk-heatmap', 'title' => 'Peta Risiko (Likelihood × Impact)', 'subtitle' => 'Angka = jumlah risiko pada sel; warna sel = Risk Level dari skornya.',
            'kind' => 'heatmap', 'cells' => $cells, 'levels' => $levels,
            'likelihood' => collect(RiskAssessment::LIKELIHOOD)->map(fn ($m) => $m['label'])->all(),
            'impact' => collect(RiskAssessment::IMPACT)->map(fn ($m) => $m['label'])->all(),
            'labels' => [], 'series' => [],
        ];
    }

    private function followUpCounts(Collection $items, callable $status): array
    {
        return collect(self::FOLLOW_UP)->keys()->mapWithKeys(fn ($s) => [$s => $items->filter(fn ($item) => $status($item) === $s)->count()])->all();
    }

    private function classificationOf(Finding $finding): string
    {
        return $finding->classification ?: 'Belum diklasifikasi';
    }

    /** Urutan baris grafik klasifikasi: 4 klasifikasi template DTS, lalu nilai lama / belum diklasifikasi bila ada. */
    private function classificationOrder(Collection $findings): array
    {
        return collect(config('findings.classifications'))->merge($findings->map(fn ($f) => $this->classificationOf($f)))->unique()->values()->all();
    }

    private function foldOther(array $counts): array
    {
        if (count($counts) <= self::TOP) {
            return $counts;
        }

        return array_slice($counts, 0, self::TOP - 1, true) + ['Lainnya' => array_sum(array_slice($counts, self::TOP - 1))];
    }

    /* ------------------------------------------------------------------ Flowchart alur audit */

    /**
     * Simpul flowchart (urutan alur), masing-masing dengan pelaku, jumlah dokumen, rincian status, dan tautan modul;
     * keputusan (◇) menampilkan jumlah yang dikembalikan / ditolak. Ditambah posisi tahap tiap engagement.
     */
    public function flow(): array
    {
        $plans = $this->plans();
        $engagements = $this->engagements()->loadMissing('spt');
        $sptIds = $engagements->pluck('spt_id')->filter();
        $spts = Spt::where(fn ($q) => $q->whereIn('audit_plan_id', $plans->pluck('id'))->orWhereIn('id', $sptIds))->get();
        $procedures = AuditProcedure::whereIn('audit_engagement_id', $engagements->pluck('id'))->get();
        $papers = WorkingPaper::whereIn('audit_engagement_id', $engagements->pluck('id'))->get();
        $sections = WorkingPaperSection::whereIn('working_paper_id', $papers->pluck('id'))->get();
        $findings = $this->findingQuery()->get();
        $lhps = Lhp::whereIn('spt_id', $spts->pluck('id'))->get();
        $recommendations = $this->recommendations();
        // Posisi engagement di tiap tahap (current_stage), sama dengan grafik "Posisi Engagement per Tahap"
        $here = fn (string ...$stages) => $engagements->whereIn('current_stage', $stages)->count();
        $orphans = $this->approvedSptsWithoutEngagement()->count();
        $part = fn (array $counts, array $colors) => array_map(fn ($label, $count, $color) => ['label' => $label, 'count' => $count, 'color' => $color], array_keys($counts), array_values($counts), array_slice(array_pad($colors, count($counts), 'other'), 0, count($counts)));
        $param = array_filter(['year' => $this->year, 'department' => $this->departmentId]);

        $nodes = [
            [
                'key' => 'plan', 'title' => 'Annual Audit', 'actor' => 'Administrator · Penanggungjawab', 'icon' => 'fa-calendar-check', 'total' => $plans->count(),
                'unit' => 'audit', 'url' => route('audit-plans.index', ['year' => $this->year]),
                'parts' => $part(['Completed' => $plans->where('status', 'Completed')->count(), 'In Progress' => $plans->where('status', 'In Progress')->count(), 'Planned' => $plans->where('status', 'Planned')->count()], ['closed', 'progress', 'open']),
                'hint' => 'Penanggungjawab menetapkan Penyelia.',
            ],
            [
                'key' => 'spt', 'title' => 'Surat Perintah Tugas', 'actor' => 'Penyelia menyusun · Penanggungjawab menyetujui', 'icon' => 'fa-file-signature', 'total' => $spts->count(),
                'unit' => 'SPT', 'url' => route('spt.index'),
                'parts' => $part(['Completed' => $spts->filter->isCompleted()->count(), 'Approved' => $spts->filter(fn ($s) => $s->status === 'APPROVED' && ! $s->isCompleted())->count(), 'Review / Draft' => $spts->reject(fn ($s) => $s->status === 'APPROVED')->count()], ['closed', 'progress', 'open']),
                'decision' => ['question' => 'Disetujui Penanggungjawab?', 'back' => $spts->reject(fn ($s) => $s->status === 'APPROVED')->count(), 'backLabel' => 'menunggu / dikembalikan'],
                'here' => $here('SPT'),
                'warning' => $orphans > 0 ? "{$orphans} SPT disetujui belum dibuatkan engagement." : null,
            ],
            [
                'key' => 'ap', 'title' => 'Audit Program', 'actor' => 'Ketua Tim · Penyelia · Penanggungjawab', 'icon' => 'fa-list-check', 'total' => $procedures->count(),
                'unit' => 'prosedur', 'url' => route('audit-programs.index'),
                'parts' => $part(['Approved PJ' => $procedures->where('status', 'Reviewed')->count(), 'Berjalan' => $procedures->filter(fn ($p) => in_array($p->status, ['In Progress', 'Completed', 'Penyelia Reviewed'], true))->count(), 'Belum dimulai' => $procedures->where('status', 'Not Started')->count()], ['closed', 'progress', 'open']),
                'here' => $here('Audit Program'),
            ],
            [
                'key' => 'kkp', 'title' => 'Kertas Kerja Pemeriksaan', 'actor' => 'Anggota Tim · Ketua Tim meninjau', 'icon' => 'fa-folder-open', 'total' => $sections->count(),
                'unit' => 'Judul KKP', 'url' => route('working-papers.index'),
                'parts' => $part(['Disetujui' => $sections->where('review_status', 'approved')->count(), 'Diajukan' => $sections->where('review_status', 'submitted')->count(), 'Draft' => $sections->where('review_status', 'draft')->count(), 'Dikembalikan' => $sections->where('review_status', 'returned')->count()], ['closed', 'progress', 'open', 'overdue']),
                'decision' => ['question' => 'Disetujui Ketua Tim?', 'back' => $sections->where('review_status', 'returned')->count(), 'backLabel' => 'dikembalikan'],
                'here' => $here('KKP'),
            ],
            [
                'key' => 'dts', 'title' => 'Daftar Temuan Sementara', 'actor' => 'Ketua Tim · Penyelia menyetujui', 'icon' => 'fa-magnifying-glass-chart', 'total' => $findings->count(),
                'unit' => 'temuan', 'url' => route('findings.index'),
                'parts' => $part(['Persetujuan' => $findings->where('dts_stage', 'Persetujuan')->count(), 'DTS' => $findings->where('dts_stage', 'DTS')->count(), 'Draft DTS' => $findings->where('dts_stage', 'Draft DTS')->count(), 'Ditolak' => $findings->where('dts_stage', 'Ditolak')->count()], ['closed', 'progress', 'open', 'overdue']),
                'decision' => ['question' => 'Disetujui Penyelia?', 'back' => $findings->where('dts_stage', 'Ditolak')->count(), 'backLabel' => 'ditolak'],
                'here' => $here('DTS'),
            ],
            [
                'key' => 'lhp', 'title' => 'Laporan Audit (LHA)', 'actor' => 'Penyelia menyusun · Penanggungjawab menyetujui', 'icon' => 'fa-file-contract', 'total' => $lhps->count(),
                'unit' => 'laporan', 'url' => route('lhps.index'),
                'parts' => $part(['Bertanda tangan' => $lhps->filter->isCompleted()->count(), 'Disetujui' => $lhps->filter(fn ($l) => in_array($l->status, ['APPROVED', 'FINAL'], true) && ! $l->isCompleted())->count(), 'Draft / Review' => $lhps->reject(fn ($l) => in_array($l->status, ['APPROVED', 'FINAL'], true))->count()], ['closed', 'progress', 'open']),
                'here' => $here('LHA', 'Executive Summary'),
            ],
            [
                'key' => 'mtl', 'title' => 'Monitoring Tindak Lanjut', 'actor' => 'Group Divisi menindaklanjuti · Auditor memverifikasi', 'icon' => 'fa-rotate', 'total' => $recommendations->count(),
                'unit' => 'rekomendasi', 'url' => route('tindak-lanjut.index'),
                'parts' => $part($this->followUpCounts($recommendations, fn ($r) => $r->display_status), array_values(self::FOLLOW_UP)),
                'here' => $here('Monitoring Tindak Lanjut'),
            ],
            [
                'key' => 'closed', 'title' => 'Engagement Selesai', 'actor' => 'Seluruh tahap selesai', 'icon' => 'fa-flag-checkered', 'total' => $engagements->where('current_stage', AuditEngagement::CLOSED)->count(),
                'unit' => 'engagement', 'url' => route('audit-engagements.index'), 'terminal' => true,
                'parts' => [],
            ],
        ];

        $stages = AuditEngagement::stageOptions();

        return [
            'nodes' => $nodes,
            'stages' => collect($stages)->map(fn ($stage) => AuditEngagement::stageMeta($stage)['short'])->all(),
            'engagements' => $engagements->map(fn (AuditEngagement $e) => [
                'code' => $e->engagement_code, 'title' => $e->title, 'division' => $e->department?->name ?? '-', 'progress' => (int) $e->progress,
                'stage' => max(0, (int) array_search($e->current_stage, $stages, true)), 'url' => route('audit-engagements.show', $e),
            ])->values()->all(),
            'query' => $param,
        ];
    }
}
