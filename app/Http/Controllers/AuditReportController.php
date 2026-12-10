<?php

namespace App\Http\Controllers;

use App\Exports\AuditReportExport;
use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\Department;
use App\Support\AuditReportBuilder;
use App\Support\AuditReportVisuals;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Audit Reports — laporan siap tampil, PDF (landscape), dan Excel dari data seluruh modul.
 */
class AuditReportController extends Controller
{
    public function index(Request $request): View
    {
        [$year, $departmentId] = $this->filters($request);

        $lastGenerated = DB::table('report_logs')->selectRaw('report_key, MAX(created_at) as last_at')
            ->groupBy('report_key')->pluck('last_at', 'report_key');

        return view('reports.index', [
            'reports' => AuditReportBuilder::REPORTS,
            'lastGenerated' => $lastGenerated,
            'year' => $year,
            'departmentId' => $departmentId,
            'years' => $this->availableYears($year),
            'departments' => Department::ordered()->get(['id', 'name', 'code', 'status']),
        ]);
    }

    public function show(Request $request, string $report): View
    {
        [$year, $departmentId, $builder, $data] = $this->prepare($request, $report, 'view');

        return view('reports.show', [
            'report' => $data,
            'year' => $year,
            'departmentId' => $departmentId,
            'departmentName' => $builder->departmentName(),
            'years' => $this->availableYears($year),
            'departments' => Department::ordered()->get(['id', 'name', 'code', 'status']),
        ]);
    }

    /** Tampilan grafik laporan (tombol "Grafik"): chart & bar otomatis dari data laporan yang sama. */
    public function visual(Request $request, string $report): View
    {
        abort_unless(array_key_exists($report, AuditReportBuilder::REPORTS), 404);
        [$year, $departmentId] = $this->filters($request);
        $visuals = new AuditReportVisuals($year, $departmentId);
        $this->log($request, $report, 'chart', $year, $departmentId);

        return view('reports.visual', [
            'report' => ['key' => $report] + AuditReportBuilder::REPORTS[$report] + $visuals->charts($report),
            'reports' => AuditReportBuilder::REPORTS,
            'year' => $year,
            'departmentId' => $departmentId,
            'departmentName' => $visuals->departmentName(),
            'years' => $this->availableYears($year),
            'departments' => Department::ordered()->get(['id', 'name', 'code', 'status']),
        ]);
    }

    /** Flowchart alur audit (tombol "Flowchart"): Annual Audit → SPT → AP → KKP → DTS → Laporan → MTL dengan jumlah dokumen. */
    public function flowchart(Request $request): View
    {
        [$year, $departmentId] = $this->filters($request);
        $visuals = new AuditReportVisuals($year, $departmentId);
        $this->log($request, 'flowchart', 'flowchart', $year, $departmentId);

        return view('reports.flowchart', [
            'flow' => $visuals->flow(),
            'year' => $year,
            'departmentId' => $departmentId,
            'departmentName' => $visuals->departmentName(),
            'years' => $this->availableYears($year),
            'departments' => Department::ordered()->get(['id', 'name', 'code', 'status']),
        ]);
    }

    public function pdf(Request $request, string $report)
    {
        [$year, , $builder, $data] = $this->prepare($request, $report, 'pdf');

        return Pdf::loadView('reports.pdf', [
            'report' => $data,
            'meta' => $this->meta($request, $year, $builder),
        ])->setPaper('a4', 'landscape')->download($this->filename($data, $year, 'pdf'));
    }

    public function excel(Request $request, string $report)
    {
        [$year, , $builder, $data] = $this->prepare($request, $report, 'excel');

        return Excel::download(new AuditReportExport($data, $this->meta($request, $year, $builder)), $this->filename($data, $year, 'xlsx'));
    }

    /** @return array{0:int,1:?int,2:AuditReportBuilder,3:array} */
    private function prepare(Request $request, string $report, string $format): array
    {
        abort_unless(array_key_exists($report, AuditReportBuilder::REPORTS), 404);
        [$year, $departmentId] = $this->filters($request);
        $builder = new AuditReportBuilder($year, $departmentId);

        $this->log($request, $report, $format, $year, $departmentId);

        return [$year, $departmentId, $builder, $builder->build($report)];
    }

    private function log(Request $request, string $report, string $format, int $year, ?int $departmentId): void
    {
        DB::table('report_logs')->insert([
            'report_key' => $report,
            'format' => $format,
            'year' => $year,
            'department_id' => $departmentId,
            'user_id' => $request->user()->id,
            'created_at' => now(),
        ]);
    }

    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'department' => ['nullable', 'integer', 'exists:departments,id'],
        ]);

        return [(int) ($validated['year'] ?? now()->year), isset($validated['department']) ? (int) $validated['department'] : null];
    }

    /** Tahun yang memiliki data (Annual Audit / Engagement) + tahun berjalan. */
    private function availableYears(int $selected): array
    {
        return AuditPlan::pluck('fiscal_year')
            ->merge(AuditEngagement::pluck('start_date')->map->year)
            ->push(now()->year, $selected)
            ->unique()->sortDesc()->values()->all();
    }

    private function meta(Request $request, int $year, AuditReportBuilder $builder): array
    {
        return [
            'year' => $year,
            'department' => $builder->departmentName(),
            'generated_at' => now()->locale('id')->translatedFormat('d F Y H:i'),
            'generated_by' => $request->user()->name,
        ];
    }

    private function filename(array $report, int $year, string $extension): string
    {
        return Str::slug($report['title']).'-'.$year.'.'.$extension;
    }
}
