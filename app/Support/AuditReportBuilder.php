<?php

namespace App\Support;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\Exsum;
use App\Models\ExsumItem;
use App\Models\Finding;
use App\Models\Recommendation;
use App\Models\RiskAssessment;
use App\Models\RiskLevel;
use App\Support\Risk\RiskAccess;
use App\Support\Risk\RiskStatistics;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Audit Reports — menyusun laporan dari data modul (Annual Audit, Engagement, Audit Program,
 * Kertas Kerja Pemeriksaan, Daftar Temuan Sementara, Recommendations, Risk Assessment).
 *
 * Setiap laporan: ['summary' => [[label, value, tone]], 'sections' => [[title, columns, rows]]].
 */
class AuditReportBuilder
{
    public const REPORTS = [
        'annual-plan' => [
            'title' => 'Annual Audit Report',
            'description' => 'Ringkasan seluruh audit yang direncanakan (PKPT, Desk Audit, Special Audit), status, dan progres tahun berjalan.',
            'icon' => 'fa-clipboard-list',
            'source' => 'Annual Audit',
        ],
        'progress' => [
            'title' => 'Audit Progress Report',
            'description' => 'Status engagement yang sedang berjalan beserta persentase penyelesaian, prosedur, dan kertas kerja.',
            'icon' => 'fa-chart-simple',
            'source' => 'Audit Engagement · Audit Program · Kertas Kerja Pemeriksaan',
        ],
        'findings' => [
            'title' => 'Daftar Temuan Sementara Report',
            'description' => 'Rincian seluruh temuan audit (DTS) dengan tingkat risiko, tahapan DTS, dan status tindak lanjut.',
            'icon' => 'fa-magnifying-glass-chart',
            'source' => 'Daftar Temuan Sementara',
        ],
        'high-risk' => [
            'title' => 'High Risk Findings Report',
            'description' => 'Temuan berisiko Critical dan High yang memerlukan perhatian segera manajemen.',
            'icon' => 'fa-triangle-exclamation',
            'source' => 'Daftar Temuan Sementara',
        ],
        'overdue' => [
            'title' => 'Overdue Findings Report',
            'description' => 'Seluruh temuan dan rekomendasi (action plan) yang telah melewati target waktu penyelesaian.',
            'icon' => 'fa-circle-exclamation',
            'source' => 'Daftar Temuan Sementara · Recommendations',
        ],
        'follow-up' => [
            'title' => 'Follow Up Report',
            'description' => 'Status implementasi rekomendasi / action plan dan aktivitas tindak lanjut.',
            'icon' => 'fa-rotate',
            'source' => 'Recommendations',
        ],
        'risk' => [
            'title' => 'Risk Assessment Report',
            'description' => 'Risk universe, skor risiko (Likelihood × Impact), efektivitas kontrol, dan prioritas audit.',
            'icon' => 'fa-shield-halved',
            'source' => 'Risk Assessment',
        ],
        'summary' => [
            'title' => 'Management Summary Report',
            'description' => 'Ringkasan eksekutif untuk manajemen dan pelaporan kepada Direksi / Dewan Komisaris.',
            'icon' => 'fa-chart-column',
            'source' => 'Seluruh modul',
        ],
        'exsum' => [
            'title' => 'EXSUM — Rating Temuan & Lesson Learned',
            'description' => 'Rating High / Moderate / Low temuan PKPT per Group Divisi (parameter audit universe tahun berikutnya) dan lesson learned per penugasan untuk laporan Internal Audit Danantara.',
            'icon' => 'fa-file-invoice',
            'source' => 'Executive Summary (Laporan Audit)',
        ],
    ];

    public function __construct(protected int $year, protected ?int $departmentId = null) {}

    public function build(string $key): array
    {
        $method = lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $key))));

        return ['key' => $key] + self::REPORTS[$key] + $this->{$method}();
    }

    public function departmentName(): string
    {
        return $this->departmentId ? (Department::find($this->departmentId)?->name ?? '-') : 'Semua Group Divisi';
    }

    /* ------------------------------------------------------------------ Query dasar */

    protected function plans(): Collection
    {
        return AuditPlan::with(['division', 'auditor', 'engagements'])
            ->where('fiscal_year', $this->year)
            ->when($this->departmentId, fn ($q) => $q->where('division_id', $this->departmentId))
            ->orderBy('nomor_pkpt')->get();
    }

    protected function engagements(): Collection
    {
        return AuditEngagement::with(['department', 'lead', 'procedures', 'workingPapers', 'findings'])
            ->whereYear('start_date', $this->year)
            ->when($this->departmentId, fn ($q) => $q->where('department_id', $this->departmentId))
            ->orderBy('engagement_code')->get();
    }

    protected function findingQuery(): Builder
    {
        return Finding::with(['engagement', 'department', 'recommendations'])
            ->where(fn ($q) => $q->whereHas('engagement', fn ($e) => $e->whereYear('start_date', $this->year))
                ->orWhere(fn ($q) => $q->whereNull('audit_engagement_id')->whereYear('created_at', $this->year)))
            ->when($this->departmentId, fn ($q) => $q->where('department_id', $this->departmentId))
            ->orderBy('nomor_dts');
    }

    protected function recommendations(): Collection
    {
        $findingIds = $this->findingQuery()->pluck('id');

        return Recommendation::with(['finding.department', 'finding.engagement'])->whereIn('finding_id', $findingIds)->orderBy('rec_code')->get();
    }

    /**
     * EXSUM tahun laporan (tanggal EXSUM), hanya penugasan yang mencantumkan user (Super Admin: seluruhnya).
     *
     * @return Collection<int, Exsum>
     */
    protected function exsums(): Collection
    {
        if (! Exsum::ready()) {
            return collect();
        }
        $user = auth()->user();

        return Exsum::with(['spt.department', 'lhp', 'items.finding.department'])
            ->whereYear('tanggal', $this->year)
            ->when($this->departmentId, fn ($q) => $q->whereHas('spt', fn ($s) => $s->where('department_id', $this->departmentId)))
            ->when($user, fn ($q) => $q->visibleTo($user))
            ->orderBy('tanggal')->orderBy('id')->get();
    }

    /** Group Divisi poin EXSUM: Group Divisi temuan, atau Group Divisi SPT. */
    protected static function exsumDivision(ExsumItem $item, Exsum $exsum): string
    {
        return $item->finding?->department?->name ?? $exsum->spt?->department?->name ?? 'Tanpa Group Divisi';
    }

    protected function risks(): Collection
    {
        $user = auth()->user();

        // Mengikuti hak akses modul Risk Assessment: tanpa hak lihat = kosong, Risk Owner = divisinya saja
        if ($user && ! RiskAccess::can($user, 'view')) {
            return collect();
        }

        return RiskAssessment::with('department')
            ->where('year', $this->year)
            ->when($this->departmentId, fn ($q) => $q->where('department_id', $this->departmentId))
            ->when($user, fn ($q) => $q->visibleTo($user))
            ->orderByDesc('risk_score')->orderBy('risk_code')->get();
    }

    /* ------------------------------------------------------------------ Laporan */

    private function annualPlan(): array
    {
        $plans = $this->plans();

        return [
            'summary' => [
                ['Total Annual Audit', $plans->count(), 'dark'],
                ['PKPT', $plans->where('type', 'PKPT')->count(), 'blue'],
                ['Desk Audit', $plans->where('type', 'Desk Audit')->count(), 'violet'],
                ['Special Audit', $plans->where('type', 'Special Audit')->count(), 'orange'],
                ['Rata-rata Progres', round((float) $plans->avg(fn (AuditPlan $p) => $p->display_progress)).'%', 'green'],
            ],
            'sections' => [[
                'title' => "Daftar Annual Audit Tahun {$this->year}",
                'columns' => ['No. PKPT', 'Judul Audit', 'Tipe', 'Group Divisi', 'Priority', 'Auditor', 'Mulai', 'Selesai', 'Engagement', 'Status', 'Progres'],
                'rows' => $plans->map(fn (AuditPlan $p) => [
                    $p->nomor_pkpt, $p->title, $p->type, $p->division?->name ?? '-', $p->priority_label,
                    $p->auditor?->name ?? '-', $p->start_date?->toDateString() ?? '-', $p->end_date?->toDateString() ?? '-',
                    $p->engagements->pluck('engagement_code')->implode(', ') ?: '-', $p->status, $p->display_progress.'%',
                ])->all(),
            ]],
        ];
    }

    private function progress(): array
    {
        $engagements = $this->engagements();

        return [
            'summary' => [
                ['Total Engagement', $engagements->count(), 'dark'],
                ['Planned', $engagements->where('status', 'Planned')->count(), 'gray'],
                ['In Progress', $engagements->where('status', 'In Progress')->count(), 'blue'],
                ['Closed', $engagements->where('status', 'Closed')->count(), 'green'],
                ['Rata-rata Penyelesaian', round((float) $engagements->avg('progress')).'%', 'green'],
            ],
            'sections' => [[
                'title' => "Progres Audit Engagement Tahun {$this->year}",
                'columns' => ['Engagement', 'Judul', 'Group Divisi', 'Lead Auditor', 'Periode', 'Tahap', 'Status', 'Penyelesaian', 'Prosedur Selesai', 'KKP Ditinjau', 'Temuan'],
                'rows' => $engagements->map(fn (AuditEngagement $e) => [
                    $e->engagement_code, $e->title, $e->department?->name ?? '-', $e->lead?->name ?? '-',
                    $e->start_date->toDateString().' s.d. '.$e->end_date->toDateString(), $e->current_stage, $e->status, $e->progress.'%',
                    $e->procedures->filter->isDone()->count().' / '.$e->procedures->count(),
                    $e->workingPapers->where('status', 'Reviewed')->count().' / '.$e->workingPapers->count(),
                    $e->findings->count(),
                ])->all(),
            ]],
        ];
    }

    /** Rincian temuan (judul, rekomendasi) pada laporan hanya yang SPT-nya mencantumkan user; laporan angka tetap seluruhnya. */
    protected function visibleFindings(): Builder
    {
        $user = auth()->user();

        return $this->findingQuery()->when($user, fn (Builder $query) => $query->visibleTo($user));
    }

    private function findingRows(Collection $findings, bool $withRecommendation = false): array
    {
        return $findings->map(fn (Finding $f) => array_merge([
            $f->nomor_dts, $f->title, $f->engagement?->engagement_code ?? '-', $f->department?->name ?? '-', $f->classification ?: '-',
            $f->risk_level, $f->pic ?: '-', $f->target_selesai?->toDateString() ?? '-', $f->dts_stage, $f->follow_up_status,
        ], $withRecommendation ? [$f->plainText('rekomendasi') ?: '-'] : []))->all();
    }

    private const FINDING_COLUMNS = ['ID DTS', 'Judul Temuan', 'Engagement', 'Group Divisi', 'Klasifikasi Temuan', 'Risk Level', 'PIC', 'Due Date', 'Tahap DTS', 'Status'];

    private function findings(): array
    {
        $findings = $this->visibleFindings()->get();

        return [
            'summary' => [
                ['Total Findings', $findings->count(), 'dark'],
                ['Extreme', $findings->where('severity', 'CRITICAL')->count(), 'red'],
                ['High', $findings->where('severity', 'HIGH')->count(), 'orange'],
                ['Open', $findings->filter(fn ($f) => $f->follow_up_status === 'Open')->count(), 'blue'],
                ['Overdue', $findings->filter(fn ($f) => $f->follow_up_status === 'Overdue')->count(), 'red'],
                ['Closed', $findings->filter(fn ($f) => $f->follow_up_status === 'Closed')->count(), 'green'],
            ],
            'sections' => [[
                'title' => 'Daftar Temuan Audit',
                'columns' => self::FINDING_COLUMNS,
                'rows' => $this->findingRows($findings),
            ]],
        ];
    }

    private function highRisk(): array
    {
        $findings = $this->visibleFindings()->whereIn('severity', ['CRITICAL', 'HIGH'])->get();
        $open = $findings->filter(fn ($f) => $f->follow_up_status !== 'Closed');

        return [
            'summary' => [
                ['Temuan Risiko Tinggi', $findings->count(), 'dark'],
                ['Extreme', $findings->where('severity', 'CRITICAL')->count(), 'red'],
                ['High', $findings->where('severity', 'HIGH')->count(), 'orange'],
                ['Belum Closed', $open->count(), 'blue'],
                ['Overdue', $findings->filter(fn ($f) => $f->follow_up_status === 'Overdue')->count(), 'red'],
            ],
            'sections' => [[
                'title' => 'Temuan High Risk',
                'columns' => [...self::FINDING_COLUMNS, 'Rekomendasi'],
                'rows' => $this->findingRows($findings->sortBy('nomor_dts')->values(), true),
            ]],
        ];
    }

    private function overdue(): array
    {
        $findings = $this->visibleFindings()->get()->filter(fn ($f) => $f->follow_up_status === 'Overdue')->values();
        $recommendations = $this->recommendations()->filter->isOverdue()->values();
        $late = fn ($date) => $date ? (int) $date->diffInDays(today()) : 0;

        return [
            'summary' => [
                ['Temuan Overdue', $findings->count(), 'red'],
                ['Rekomendasi Overdue', $recommendations->count(), 'orange'],
                ['Rata-rata Keterlambatan', ($recommendations->isNotEmpty() ? round($recommendations->avg(fn ($r) => $late($r->target_date))) : 0).' hari', 'dark'],
            ],
            'sections' => [
                [
                    'title' => 'Temuan Melewati Target Waktu',
                    'columns' => ['ID DTS', 'Judul Temuan', 'Group Divisi', 'Risk Level', 'PIC', 'Due Date', 'Hari Terlambat', 'Tahap DTS'],
                    'rows' => $findings->map(fn (Finding $f) => [
                        $f->nomor_dts, $f->title, $f->department?->name ?? '-', $f->risk_level, $f->pic ?: '-',
                        $f->target_selesai?->toDateString() ?? '-', $late($f->target_selesai), $f->dts_stage,
                    ])->all(),
                ],
                [
                    'title' => 'Rekomendasi / Action Plan Melewati Target',
                    'columns' => ['Rec ID', 'Finding', 'Group Divisi', 'Priority', 'Rekomendasi', 'PIC', 'Target', 'Hari Terlambat', 'Status'],
                    'rows' => $recommendations->map(fn (Recommendation $r) => [
                        $r->rec_code, $r->finding?->nomor_dts ?? '-', $r->finding?->department?->name ?? '-', $r->priority, $r->recommendation,
                        $r->pic, $r->target_date->toDateString(), $late($r->target_date), $r->status,
                    ])->all(),
                ],
            ],
        ];
    }

    private function followUp(): array
    {
        $recommendations = $this->recommendations();
        $counts = collect(Recommendation::DISPLAY_STATUSES)->mapWithKeys(fn ($s) => [$s => $recommendations->filter(fn ($r) => $r->display_status === $s)->count()]);
        $total = $recommendations->count();

        return [
            'summary' => [
                ['Total Rekomendasi', $total, 'dark'],
                ['Open', $counts['Open'], 'blue'],
                ['In Progress', $counts['In Progress'], 'violet'],
                ['Overdue', $counts['Overdue'], 'red'],
                ['Closed', $counts['Closed'], 'green'],
                ['Implementation Rate', ($total ? round($counts['Closed'] / $total * 100) : 0).'%', 'green'],
            ],
            'sections' => [[
                'title' => 'Status Implementasi Rekomendasi',
                'columns' => ['Rec ID', 'Finding', 'Group Divisi', 'Risk', 'Priority', 'Rekomendasi', 'PIC', 'Target', 'Status', 'Closed', 'Bukti / Verifikasi'],
                'rows' => $recommendations->map(fn (Recommendation $r) => [
                    $r->rec_code, ($r->finding?->nomor_dts ?? '-').' — '.($r->finding?->title ?? '-'), $r->finding?->department?->name ?? '-',
                    $r->risk_level, $r->priority, $r->recommendation, $r->pic, $r->target_date->toDateString(), $r->display_status,
                    $r->closed_at?->toDateString() ?? '-', $r->closure_note ?: ($r->progress_note ?: '-'),
                ])->all(),
            ]],
        ];
    }

    private function risk(): array
    {
        $risks = $this->risks();
        $levels = RiskLevel::map();
        $levelCounts = RiskStatistics::levelCounts($risks);

        return [
            'summary' => [
                ['Total Risiko', $risks->count(), 'dark'],
                ...collect($levelCounts)->map(fn ($count, $level) => [$level, $count, $levels[$level]['color']])->values()->all(),
            ],
            'sections' => [
                [
                    'title' => 'Risk Universe (urut skor tertinggi)',
                    'columns' => ['Risk ID', 'Risiko', 'Jenis Risiko', 'Group Divisi', 'Likelihood', 'Impact', 'Skor', 'Level', 'Efektivitas Kontrol', 'Status Mitigasi'],
                    'rows' => $risks->map(fn (RiskAssessment $r) => [
                        $r->risk_code, $r->title, $r->category, $r->division_name, $r->likelihood.' - '.$r->likelihood_label, $r->impact.' - '.$r->impact_label,
                        $r->risk_score, $r->risk_level, $r->control_effectiveness, $r->status,
                    ])->all(),
                ],
                [
                    'title' => 'Ranking Risiko per Group Divisi (urut total skor tertinggi)',
                    'columns' => ['Rank', 'Group Divisi', ...array_keys($levelCounts), 'Total Risiko', 'Total Skor', 'Skor Rata-rata'],
                    'rows' => collect(RiskStatistics::ranking($risks))->map(fn (array $row) => [
                        $row['rank'], $row['name'], ...array_values($row['levels']), $row['count'], $row['total_score'], $row['average'],
                    ])->all(),
                ],
            ],
        ];
    }

    private function summary(): array
    {
        $plans = $this->plans();
        $engagements = $this->engagements();
        $findings = $this->findingQuery()->get();
        $recommendations = $this->recommendations();
        $risks = $this->risks();
        $closed = $recommendations->where('status', 'Closed')->count();

        return [
            'summary' => [
                ['Annual Audit', $plans->count(), 'dark'],
                ['Engagement Berjalan', $engagements->where('status', 'In Progress')->count(), 'blue'],
                ['Total Temuan', $findings->count(), 'orange'],
                ['Temuan Extreme / High Risk', $findings->whereIn('severity', ['CRITICAL', 'HIGH'])->count(), 'red'],
                ['Implementation Rate', ($recommendations->count() ? round($closed / $recommendations->count() * 100) : 0).'%', 'green'],
                ['Risiko '.implode('/', array_slice(RiskLevel::names(), 0, 2)), $risks->whereIn('risk_level', array_slice(RiskLevel::names(), 0, 2))->count(), 'red'],
            ],
            'sections' => [
                [
                    'title' => '1. Pelaksanaan Rencana Audit',
                    'columns' => ['Status', 'Jumlah Annual Audit', 'Persentase'],
                    'rows' => $plans->groupBy('status')->map(fn ($g, $status) => [$status, $g->count(), $this->pct($g->count(), $plans->count())])->values()->all(),
                ],
                [
                    'title' => '2. Posisi Audit Engagement per Tahap',
                    'columns' => ['Tahap', 'Jumlah Engagement', 'Engagement'],
                    'rows' => collect(AuditEngagement::stageOptions())->map(fn ($stage) => [
                        $stage, $engagements->where('current_stage', $stage)->count(), $engagements->where('current_stage', $stage)->pluck('engagement_code')->implode(', ') ?: '-',
                    ])->filter(fn ($row) => $row[1] > 0)->values()->all(),
                ],
                [
                    'title' => '3. Temuan per Tingkat Risiko & Status Tindak Lanjut',
                    'columns' => ['Risk Level', 'Total', 'Open', 'In Progress', 'Overdue', 'Closed'],
                    'rows' => collect(Finding::SEVERITIES)->map(fn ($label, $severity) => [
                        $label, $findings->where('severity', $severity)->count(),
                        ...collect(Finding::FOLLOW_UP_STATUSES)->map(fn ($s) => $findings->where('severity', $severity)->filter(fn ($f) => $f->follow_up_status === $s)->count())->all(),
                    ])->values()->all(),
                ],
                [
                    'title' => '4. Temuan per Group Divisi',
                    'columns' => ['Group Divisi', 'Total Temuan', 'High Risk', 'Belum Closed'],
                    'rows' => $findings->groupBy(fn ($f) => $f->department?->name ?? '-')->map(fn ($g, $dept) => [
                        $dept, $g->count(), $g->whereIn('severity', ['CRITICAL', 'HIGH'])->count(), $g->filter(fn ($f) => $f->follow_up_status !== 'Closed')->count(),
                    ])->sortByDesc(1)->values()->all(),
                ],
                [
                    'title' => '5. Rekomendasi Overdue yang Memerlukan Perhatian',
                    'columns' => ['Rec ID', 'Finding', 'PIC', 'Target', 'Priority'],
                    'rows' => $recommendations->filter->isOverdue()->sortBy('target_date')->take(10)->map(fn ($r) => [
                        $r->rec_code, $r->finding?->title ?? '-', $r->pic, $r->target_date->toDateString(), $r->priority,
                    ])->values()->all(),
                ],
            ],
        ];
    }

    private function exsum(): array
    {
        $exsums = $this->exsums();
        $items = $exsums->flatMap(fn (Exsum $exsum) => $exsum->items->map(fn (ExsumItem $item) => ['exsum' => $exsum, 'item' => $item]));
        $count = fn (string $rating) => $items->filter(fn ($row) => $row['item']->rating === $rating)->count();

        return [
            'summary' => [
                ['EXSUM', $exsums->count(), 'dark'],
                ['EXSUM Final', $exsums->filter->isFinal()->count(), 'blue'],
                ['Temuan High', $count('High'), 'red'],
                ['Temuan Moderate', $count('Moderate'), 'amber'],
                ['Temuan Low', $count('Low'), 'green'],
                ['Lesson Learned', $exsums->sum(fn (Exsum $exsum) => count($exsum->lessonLines())), 'violet'],
            ],
            'sections' => [
                [
                    'title' => '1. Rating Temuan per Group Divisi (parameter audit universe tahun berikutnya)',
                    'columns' => ['Group Divisi', ...Exsum::RATINGS, 'Belum Dirating', 'Total Temuan', 'Penugasan (EXSUM)'],
                    'rows' => $items->groupBy(fn ($row) => static::exsumDivision($row['item'], $row['exsum']))
                        ->map(fn (Collection $rows, string $division) => [
                            $division,
                            ...collect(Exsum::RATINGS)->map(fn ($rating) => $rows->filter(fn ($row) => $row['item']->rating === $rating)->count())->all(),
                            $rows->filter(fn ($row) => ! in_array($row['item']->rating, Exsum::RATINGS, true))->count(),
                            $rows->count(),
                            $rows->pluck('exsum.nomor')->unique()->implode(', '),
                        ])
                        // Urut: High terbanyak, lalu Moderate, lalu total
                        ->sortByDesc(fn ($row) => sprintf('%05d%05d%05d', $row[1], $row[2], $row[5]))->values()->all(),
                ],
                [
                    'title' => '2. Daftar Temuan & Rating',
                    'columns' => ['No. EXSUM', 'Penugasan', 'Group Divisi', 'UIC', 'Poin Temuan', 'Rating', 'Status EXSUM'],
                    'rows' => $items->map(fn ($row) => [
                        $row['exsum']->nomor, $row['exsum']->perihal, static::exsumDivision($row['item'], $row['exsum']), $row['item']->uic ?: '-',
                        $row['item']->poin ?: ($row['item']->finding?->title ?? '-'), $row['item']->rating ?: 'Belum dirating', $row['exsum']->statusMeta()['label'],
                    ])->values()->all(),
                ],
                [
                    'title' => '3. Lesson Learned per Penugasan (bahan laporan Internal Audit Danantara)',
                    'columns' => ['No. EXSUM', 'No. SPT', 'Penugasan', 'Group Divisi', 'Tanggal EXSUM', 'Status', 'Lesson Learned'],
                    'rows' => $exsums->map(fn (Exsum $exsum) => [
                        $exsum->nomor, $exsum->spt?->nomor_surat ?? '-', $exsum->perihal, $exsum->spt?->department?->name ?? '-',
                        $exsum->tanggal?->toDateString() ?? '-', $exsum->statusMeta()['label'],
                        collect($exsum->lessonLines())->map(fn ($line, $i) => ($i + 1).'. '.$line)->implode("\n") ?: '-',
                    ])->values()->all(),
                ],
            ],
        ];
    }

    private function pct(int $part, int $total): string
    {
        return ($total ? round($part / $total * 100) : 0).'%';
    }
}
