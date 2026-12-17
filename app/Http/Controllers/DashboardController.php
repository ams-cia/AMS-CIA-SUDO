<?php

namespace App\Http\Controllers;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\Finding;
use App\Models\RiskAssessment;
use App\Models\RiskLevel;
use App\Models\User;
use App\Support\AuditAccess;
use App\Support\PendingApprovals;
use App\Support\Risk\RiskAccess;
use App\Support\Risk\RiskStatistics;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Dashboard utama: seluruh angka, grafik, dan daftar diambil dari data modul
 * (Annual Audit, Daftar Temuan Sementara, Risk Assessment), bukan angka contoh.
 * Seluruh angka Annual Audit, engagement, dan temuan hanya mencakup audit yang mencantumkan nama user di SPT-nya
 * (Super Admin: semua), sehingga setiap kartu sinkron dengan kartu lainnya dan dengan menu dokumen audit.
 */
class DashboardController extends Controller
{
    /** Status Annual Audit yang dihitung sebagai "belum berjalan". */
    private const PLANNED_STATUSES = ['Draft', 'Proposed', 'Approved', 'Planned'];

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $years = AuditPlan::query()->involving($user)->distinct()->orderByDesc('fiscal_year')->pluck('fiscal_year')
            ->push((int) now()->year)->unique()->sortDesc()->values();
        // Default: semua tahun (null); dropdown memfilter ke satu tahun
        $year = $years->contains((int) $request->query('year')) ? (int) $request->query('year') : null;

        $plans = AuditPlan::with(['division', 'engagements'])->involving($user)->when($year, fn ($query) => $query->where('fiscal_year', $year))
            ->where('status', '!=', 'Cancelled')->get();
        // Temuan hanya yang boleh dibuka user (nama di SPT-nya; Super Admin semua), sama dengan menu Daftar Temuan Sementara
        $findings = Finding::visibleTo($user)->with(['department', 'recommendations'])->get();

        $followUp = $findings->groupBy(fn (Finding $finding) => $finding->follow_up_status)->map->count();
        $closed = (int) ($followUp['Closed'] ?? 0);
        $outstanding = $findings->reject(fn (Finding $finding) => $finding->follow_up_status === 'Closed');
        $overdue = $outstanding->filter(fn (Finding $finding) => $finding->follow_up_status === 'Overdue');
        $highCritical = $outstanding->whereIn('severity', ['CRITICAL', 'HIGH']);

        $completed = $plans->where('status', 'Completed')->count();

        return view('dashboard', [
            // Angka dibatasi pada audit user (false untuk Super Admin: seluruh audit)
            'ownOnly' => ! AuditAccess::seesAll($user),
            'year' => $year,
            'years' => $years,
            'yearLabel' => $year ? "tahun {$year}" : 'semua tahun',

            // Annual Audit tahun terpilih / semua tahun (di luar yang dibatalkan)
            'totalPlans' => $plans->count(),
            'completedPlans' => $completed,
            'ongoingPlans' => $plans->where('status', 'In Progress')->count(),
            'plannedPlans' => $plans->whereIn('status', self::PLANNED_STATUSES)->count(),
            'completionRate' => $plans->count() ? (int) round($completed / $plans->count() * 100) : 0,
            // Sama dengan menu Annual Audit: progres mengikuti tahap engagement (atau penilaian manual bila lebih tinggi)
            'averageProgress' => (int) round((float) $plans->avg(fn (AuditPlan $plan) => $plan->display_progress)),
            'ongoingProgress' => (int) round((float) $plans->where('status', 'In Progress')->avg(fn (AuditPlan $plan) => $plan->display_progress)),

            // Temuan yang terlihat oleh user (seluruh tahun: temuan lama yang belum selesai tetap perlu perhatian)
            'totalFindings' => $findings->count(),
            'openFindings' => $outstanding->count(),
            'highCriticalFindings' => $highCritical->count(),
            'highCriticalOverdue' => $highCritical->filter(fn (Finding $finding) => $finding->follow_up_status === 'Overdue')->count(),
            'overdueFindings' => $overdue->count(),
            'closedFindings' => $closed,
            'closureRate' => $findings->count() ? (int) round($closed / $findings->count() * 100) : 0,

            'planChart' => $year ? $this->monthlyChart($plans) : $this->yearlyChart($plans),
            'severityChart' => collect(Finding::SEVERITIES)->map(fn (string $label, string $key) => $findings->where('severity', $key)->count())
                ->mapWithKeys(fn (int $count, string $key) => [Finding::SEVERITIES[$key] => $count])->all(),
            'statusChart' => collect(Finding::FOLLOW_UP_STATUSES)->mapWithKeys(fn (string $status) => [$status => (int) ($followUp[$status] ?? 0)])->all(),

            'overdueList' => $overdue
                ->sortByDesc(fn (Finding $finding) => $finding->target_selesai ? $finding->target_selesai->diffInDays(today()) : -1)
                ->take(5)->values(),
            'upcomingPlans' => AuditPlan::with('division')->involving($user)
                ->whereDate('start_date', '>=', today())
                ->whereNotIn('status', ['Completed', 'Cancelled'])
                ->orderBy('start_date')->orderBy('nomor_pkpt')
                ->take(5)->get(),

            'risk' => $this->riskHeatmap($request, $year),

            // Widget: alur engagement per tahap & dokumen yang menunggu persetujuan user (sama dengan badge sidebar)
            'pipeline' => $this->pipeline($user, $year),
            'pendingList' => $this->pendingList($request),
        ]);
    }

    /**
     * Engagement user (namanya ada di SPT-nya; Super Admin semua) per tahap alur audit (SPT → … → MTL → Closed). Tahun terpilih mengikuti tahun Annual Audit-nya
     * (sama dengan kartu Annual Audit); engagement tanpa Annual Audit memakai tanggal mulai.
     *
     * Bentuk corong: count = engagement yang SUDAH MENCAPAI tahap itu (tahap saat ini >= tahap tsb), sehingga
     * engagement di LHA ikut terhitung di KKP & DTS. current = engagement yang sedang berada di tahap itu.
     */
    private function pipeline(User $user, ?int $year): array
    {
        $current = AuditEngagement::openTo($user)
            ->when($year, fn ($query) => $query->where(fn ($q) => $q->whereHas('auditPlan', fn ($plan) => $plan->where('fiscal_year', $year))
                ->orWhere(fn ($q) => $q->whereNull('audit_plan_id')->whereYear('start_date', $year))))
            ->pluck('current_stage')->countBy();
        $order = AuditEngagement::stageOptions();
        $reached = static fn (int $index): int => (int) collect($order)
            ->slice($index)->sum(fn (string $stage) => (int) ($current[$stage] ?? 0));
        $stages = collect($order)->values()->map(fn (string $key, int $index) => [
            'key' => $key,
            'code' => $key === AuditEngagement::CLOSED ? 'CLOSED' : AuditEngagement::STAGES[$key]['code'],
            'label' => $key === AuditEngagement::CLOSED ? 'Closed' : AuditEngagement::STAGES[$key]['label'],
            'count' => $reached($index),
            'current' => (int) ($current[$key] ?? 0),
        ]);

        return [
            'stages' => $stages->all(),
            'total' => (int) $current->sum(),
            'max' => max(1, (int) $stages->max('count')),
            'maxCurrent' => (int) $stages->max('current'),
        ];
    }

    /** Dokumen yang menunggu persetujuan / tinjauan user per menu (App\Support\PendingApprovals, sudah di-cache). */
    private function pendingList(Request $request): array
    {
        $routes = [
            'spt' => ['spt.index', 'fa-solid fa-file-signature', 'Surat Perintah Tugas'],
            'audit_program' => ['audit-programs.index', 'fa-solid fa-list-check', 'Audit Program'],
            'kkp' => ['working-papers.index', 'fa-regular fa-folder-open', 'Kertas Kerja Pemeriksaan'],
            'dts' => ['findings.index', 'fa-solid fa-magnifying-glass-chart', 'Daftar Temuan Sementara'],
            'lhp' => ['lhps.index', 'fa-solid fa-file-contract', 'Laporan Audit'],
            'batl' => ['batls.index', 'fa-solid fa-file-signature', 'BATL'],
        ];
        $counts = PendingApprovals::for($request->user());
        $items = collect($routes)->map(fn (array $meta, string $key) => [
            'key' => $key,
            'menu' => $meta[2],
            'unit' => PendingApprovals::MENUS[$key] ?? 'dokumen',
            'count' => (int) ($counts[$key] ?? 0),
            'url' => route($meta[0]),
            'icon' => $meta[1],
        ])->filter(fn (array $item) => $item['count'] > 0)->values();

        return ['items' => $items->all(), 'total' => $items->sum('count')];
    }

    /**
     * Jumlah Annual Audit per bulan rencana mulai (satu tahun terpilih), dipisah Completed / In Progress / Planned.
     *
     * @param  Collection<int, AuditPlan>  $plans
     * @return array{by: string, labels: array<int, string>, completed: array<int, int>, in_progress: array<int, int>, planned: array<int, int>}
     */
    private function monthlyChart(Collection $plans): array
    {
        return ['by' => 'month'] + $this->statusSeries(
            $plans,
            range(1, 12),
            ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
            fn (AuditPlan $plan) => $plan->start_date?->month,
        );
    }

    /**
     * Jumlah Annual Audit per tahun (tampilan semua tahun), dipisah Completed / In Progress / Planned.
     *
     * @param  Collection<int, AuditPlan>  $plans
     * @return array{by: string, labels: array<int, string>, completed: array<int, int>, in_progress: array<int, int>, planned: array<int, int>}
     */
    private function yearlyChart(Collection $plans): array
    {
        $years = $plans->pluck('fiscal_year')->unique()->sort()->values()->all();

        return ['by' => 'year'] + $this->statusSeries($plans, $years, array_map('strval', $years), fn (AuditPlan $plan) => $plan->fiscal_year);
    }

    /**
     * @param  Collection<int, AuditPlan>  $plans
     * @param  array<int, int>  $keys
     * @param  array<int, string>  $labels
     * @param  callable(AuditPlan): ?int  $keyOf
     */
    private function statusSeries(Collection $plans, array $keys, array $labels, callable $keyOf): array
    {
        $count = fn (int $key, array $statuses) => $plans
            ->filter(fn (AuditPlan $plan) => $keyOf($plan) === $key && in_array($plan->status, $statuses, true))
            ->count();

        return [
            'labels' => $labels,
            'completed' => array_map(fn (int $key) => $count($key, ['Completed']), $keys),
            'in_progress' => array_map(fn (int $key) => $count($key, ['In Progress']), $keys),
            'planned' => array_map(fn (int $key) => $count($key, self::PLANNED_STATUSES), $keys),
        ];
    }

    /**
     * Heatmap Risk Assessment tahun terpilih (atau semua tahun), hanya untuk user yang berhak melihat
     * dashboard risiko (Risk Owner hanya divisinya sendiri).
     *
     * @return array{total: int, cells: array<int, array<int, int>>, levels: array<string, array{min: int, max: int, color: string}>}|null
     */
    private function riskHeatmap(Request $request, ?int $year): ?array
    {
        if (! RiskAccess::can($request->user(), 'dashboard')) {
            return null;
        }

        $risks = RiskAssessment::query()->visibleTo($request->user())->when($year, fn ($query) => $query->where('year', $year))
            ->get(['likelihood', 'impact', 'risk_level']);

        return [
            'total' => $risks->count(),
            'cells' => RiskStatistics::heatmap($risks),
            'levels' => RiskLevel::map(),
        ];
    }
}
