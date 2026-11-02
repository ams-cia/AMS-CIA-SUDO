<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskLevel;
use App\Support\AuditTrail;
use App\Support\Risk\RiskAccess;
use App\Support\Risk\RiskFilters;
use App\Support\Risk\RiskSpreadsheet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RiskAssessmentController extends Controller
{
    private const SORTS = [
        'score_desc' => 'Risk Score tertinggi',
        'score_asc' => 'Risk Score terendah',
        'newest' => 'Terbaru',
    ];

    public function index(Request $request): View
    {
        Gate::authorize('risk.view');

        $filters = RiskFilters::from($request);
        $sort = $this->sortFrom($request);

        return view('risk-assessments.index', [
            'risks' => $this->listQuery($request, $filters, $sort)
                ->paginate((int) config('risk.per_page', 10))
                ->withQueryString(),
            'filters' => $filters,
            'options' => RiskFilters::options($request->user()),
            'sort' => $sort,
            'sorts' => self::SORTS,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('risk.export');

        $filters = RiskFilters::from($request);
        $sort = $this->sortFrom($request);
        $risks = $this->listQuery($request, $filters, $sort)->get();

        AuditTrail::record('risk.exported', null, ['total' => $risks->count(), 'filters' => RiskFilters::active($filters)]);

        return RiskSpreadsheet::download(RiskSpreadsheet::export($risks), 'risk-assessment-'.now()->format('Ymd-His').'.xlsx');
    }

    public function create(Request $request): View
    {
        Gate::authorize('risk.create');

        return view('risk-assessments.create', $this->formData($request, new RiskAssessment([
            'year' => now()->year,
            'status' => RiskAssessment::STATUSES[0],
            'control_effectiveness' => 'Not Assessed',
            'department_id' => RiskAccess::scopedDepartmentId($request->user()) ?: null,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('risk.create');

        $risk = RiskAssessment::create($this->validated($request));

        return redirect()->route('risk-assessments.show', $risk)
            ->with('status', "Risk assessment {$risk->risk_code} berhasil disimpan (skor {$risk->risk_score} — {$risk->risk_level}).");
    }

    public function show(Request $request, RiskAssessment $riskAssessment): View
    {
        abort_unless(RiskAccess::canOn($request->user(), 'view', $riskAssessment), 403);

        $riskAssessment->load(['creator', 'updater', 'department']);

        return view('risk-assessments.show', [
            'risk' => $riskAssessment,
            'canEdit' => RiskAccess::canOn($request->user(), 'edit', $riskAssessment),
            'canDelete' => RiskAccess::canOn($request->user(), 'delete', $riskAssessment),
        ]);
    }

    public function edit(Request $request, RiskAssessment $riskAssessment): View
    {
        abort_unless(RiskAccess::canOn($request->user(), 'edit', $riskAssessment), 403);

        return view('risk-assessments.edit', $this->formData($request, $riskAssessment));
    }

    public function update(Request $request, RiskAssessment $riskAssessment): RedirectResponse
    {
        abort_unless(RiskAccess::canOn($request->user(), 'edit', $riskAssessment), 403);

        $riskAssessment->update($this->validated($request, $riskAssessment));

        return redirect()->route('risk-assessments.show', $riskAssessment)
            ->with('status', "Risk assessment {$riskAssessment->risk_code} berhasil diperbarui (skor {$riskAssessment->risk_score} — {$riskAssessment->risk_level}).");
    }

    public function destroy(Request $request, RiskAssessment $riskAssessment): RedirectResponse
    {
        abort_unless(RiskAccess::canOn($request->user(), 'delete', $riskAssessment), 403);

        $riskAssessment->delete();

        return redirect()->route('risk-assessments.index')
            ->with('status', "Risk assessment {$riskAssessment->risk_code} berhasil dihapus.");
    }

    /* ------------------------------------------------------------------ Pembantu */

    private function sortFrom(Request $request): string
    {
        $sort = $request->query('sort');

        return is_string($sort) && array_key_exists($sort, self::SORTS) ? $sort : 'score_desc';
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function listQuery(Request $request, array $filters, string $sort): Builder
    {
        $query = RiskAssessment::query()->with('department')->visibleTo($request->user())->filter($filters);

        return match ($sort) {
            'score_asc' => $query->orderBy('risk_score')->orderBy('risk_code'),
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            default => $query->orderByDesc('risk_score')->orderBy('risk_code'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Request $request, RiskAssessment $risk): array
    {
        $scope = RiskAccess::scopedDepartmentId($request->user());

        return [
            'risk' => $risk,
            'nextCode' => $risk->exists ? $risk->risk_code : RiskAssessment::nextCode(),
            // Group Divisi aktif + Group Divisi risiko ini (walau sudah nonaktif)
            'departments' => Department::options($risk->department_id, ['id', 'name', 'code', 'status'])
                ->when($scope !== null, fn ($departments) => $departments->where('id', $scope))->values(),
            'levels' => RiskLevel::map(),
        ];
    }

    /**
     * Validasi form manual. Aturan skala dan duplikasi sama dengan import.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?RiskAssessment $risk = null): array
    {
        $scope = RiskAccess::scopedDepartmentId($request->user());

        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'department_id' => ['required', 'integer', Department::selectableRule($risk?->department_id),
                ...($scope !== null ? [Rule::in([$scope])] : [])],
            'unit_name' => ['nullable', 'string', 'max:255'],
            'risk_owner' => ['nullable', 'string', 'max:255'],
            'process' => ['required', 'string', 'max:255'],
            'category' => ['nullable', Rule::in(RiskAssessment::CATEGORIES)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'cause' => ['nullable', 'string', 'max:5000'],
            'impact_description' => ['nullable', 'string', 'max:5000'],
            'control_description' => ['nullable', 'string', 'max:2000'],
            'control_effectiveness' => ['nullable', Rule::in(array_keys(RiskAssessment::CONTROL_EFFECTIVENESS))],
            'likelihood' => ['required', 'integer', 'between:1,5'],
            'impact' => ['required', 'integer', 'between:1,5'],
            'mitigation' => ['nullable', 'string', 'max:5000'],
            'action_plan' => ['nullable', 'string', 'max:5000'],
            'pic' => ['nullable', 'string', 'max:255'],
            'target_date' => ['nullable', 'date'],
            'status' => ['required', Rule::in(RiskAssessment::STATUSES)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'year.required' => 'Tahun/periode wajib diisi.',
            'department_id.required' => 'Group Divisi wajib dipilih.',
            'department_id.exists' => 'Group Divisi harus dipilih dari daftar Group Divisi aktif.',
            'department_id.in' => 'Anda hanya dapat mengelola risiko untuk Group Divisi Anda.',
            'process.required' => 'Aktivitas/Proses wajib diisi.',
            'title.required' => 'Risiko wajib diisi.',
            'likelihood.required' => 'Likelihood wajib dipilih.',
            'likelihood.between' => 'Likelihood harus berada antara 1–5.',
            'impact.required' => 'Impact wajib dipilih.',
            'impact.between' => 'Impact harus berada antara 1–5.',
            'status.required' => 'Status mitigasi wajib dipilih.',
        ]);

        $data['control_effectiveness'] ??= 'Not Assessed';

        $duplicate = RiskAssessment::duplicateOf((int) $data['year'], (int) $data['department_id'], $data['process'], $data['title'], $risk?->id);

        if ($duplicate) {
            throw ValidationException::withMessages([
                'title' => "Risiko ini terindikasi duplikat dengan {$duplicate->risk_code} (Tahun, Group Divisi, Aktivitas/Proses, dan Risiko sama).",
            ]);
        }

        return $data;
    }
}
