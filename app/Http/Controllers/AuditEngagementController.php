<?php

namespace App\Http\Controllers;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Spt;
use App\Models\User;
use App\Notifications\AuditActivity;
use App\Services\CalendarNotAvailableException;
use App\Services\WorkDayCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuditEngagementController extends Controller
{
    /** Lama engagement dalam hari kerja (sama dengan Annual Audit & SPT). */
    public const DURATION_WORK_DAYS = AuditPlan::DURATION_WORK_DAYS;

    public function index(): View
    {
        $engagements = AuditEngagement::with(['auditPlan', 'spt', 'department', 'lead'])
            ->withCount(['procedures', 'procedures as done_procedures_count' => fn ($q) => $q->whereIn('status', ['Completed', 'Penyelia Reviewed', 'Reviewed'])])
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $counts = ['All' => $engagements->count()] + array_fill_keys(AuditEngagement::STATUSES, 0);
        foreach ($engagements as $engagement) {
            $counts[$engagement->status]++;
        }

        return view('audit-engagements.index', compact('engagements', 'counts'));
    }

    public function create(Request $request): View
    {
        return view('audit-engagements.create', $this->formData(
            $request->filled('audit_plan') ? (int) $request->query('audit_plan') : null
        ));
    }

    /** Ubah engagement (Administrator) memakai form yang sama dengan pembuatan engagement. */
    public function edit(AuditEngagement $auditEngagement): View
    {
        return view('audit-engagements.create', $this->formData(null, $auditEngagement));
    }

    public function update(Request $request, AuditEngagement $auditEngagement): RedirectResponse
    {
        $auditEngagement->update($this->validated($request, $auditEngagement));

        return redirect()->route('audit-engagements.show', $auditEngagement)
            ->with('status', "Audit Engagement {$auditEngagement->engagement_code} berhasil diperbarui.");
    }

    /** Hapus engagement (Administrator). Ditolak bila sudah berisi prosedur, kertas kerja, atau temuan. */
    public function destroy(AuditEngagement $auditEngagement): RedirectResponse
    {
        $used = array_filter([
            'Prosedur Audit Program' => $auditEngagement->procedures()->count(),
            'Kertas Kerja Pemeriksaan' => $auditEngagement->workingPapers()->count(),
            'Temuan' => $auditEngagement->findings()->count(),
        ]);
        if ($used) {
            $detail = collect($used)->map(fn ($count, $module) => "{$module} {$count}")->implode(', ');

            return back()->with('error', "Audit Engagement {$auditEngagement->engagement_code} masih dipakai ({$detail}) sehingga tidak dapat dihapus.");
        }

        $plan = $auditEngagement->auditPlan;
        $auditEngagement->delete();
        $plan?->refreshStatus();

        return redirect()->route('audit-engagements.index')
            ->with('status', "Audit Engagement {$auditEngagement->engagement_code} dihapus.");
    }

    /** Data form tambah / ubah engagement. */
    private function formData(?int $planId, ?AuditEngagement $engagement = null): array
    {
        $plans = AuditPlan::with(['division', 'auditor'])
            ->where(fn ($q) => $q->where('status', '!=', 'Cancelled')->when($engagement?->audit_plan_id, fn ($q, $id) => $q->orWhere('id', $id)))
            ->orderByDesc('start_date')
            ->get();

        $selectedPlan = $planId ? $plans->firstWhere('id', $planId) : null;

        $start = $engagement?->start_date?->toImmutable() ?? $selectedPlan?->start_date?->toImmutable() ?? now()->startOfDay();
        $calendarWarning = null;
        try {
            $end = app(WorkDayCalculator::class)->endDate($start, self::DURATION_WORK_DAYS);
        } catch (CalendarNotAvailableException $e) {
            $end = null;
            $calendarWarning = $e->getMessage();
        }
        // Rencana selesai Annual Audit (termasuk yang diubah manual) menjadi default periode engagement
        $end = $engagement?->end_date?->toImmutable() ?? $selectedPlan?->end_date?->toImmutable() ?? $end;

        return [
            'engagement' => $engagement,
            'plans' => $plans,
            'selectedPlan' => $selectedPlan,
            'spts' => Spt::with(['department', 'penyelia', 'ketuaTim', 'anggotaTim'])->latest()->get(),
            // Group Divisi aktif + Group Divisi yang sudah dipakai engagement / Annual Audit pilihan (walau nonaktif)
            'departments' => Department::options([$engagement?->department_id, ...$plans->pluck('division_id')->all()]),
            'auditors' => User::assignable()->orderBy('first_name')->get(),
            'defaultStart' => $start,
            'defaultEnd' => $end,
            'calendarWarning' => $calendarWarning,
            'nextCode' => AuditEngagement::nextCode($start->year),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);
        $validated['created_by'] = $request->user()->id;

        $engagement = AuditEngagement::create($validated);

        (new AuditActivity(
            'engagement',
            'Anda ditunjuk sebagai Lead Auditor',
            "Engagement {$engagement->engagement_code} — {$engagement->title} dimulai pada tahap {$engagement->current_stage}.",
            route('audit-engagements.show', $engagement),
        ))->sendTo($engagement->lead);

        return redirect()->route('audit-engagements.show', $engagement)
            ->with('status', "Audit Engagement {$engagement->engagement_code} berhasil dibuat.");
    }

    /** Validasi tambah & ubah engagement. */
    private function validated(Request $request, ?AuditEngagement $engagement = null): array
    {
        $validated = $request->validate([
            'audit_plan_id' => ['nullable', 'exists:audit_plans,id'],
            'spt_id' => ['nullable', 'exists:spts,id'],
            'title' => ['required', 'string', 'max:255'],
            // Group Divisi aktif; milik engagement ini / Annual Audit / SPT asalnya tetap sah walau nonaktif
            'department_id' => ['required', Department::selectableRule([
                $engagement?->department_id,
                AuditPlan::whereKey($request->input('audit_plan_id'))->value('division_id'),
                Spt::whereKey($request->input('spt_id'))->value('department_id'),
            ])],
            'lead_auditor_id' => ['required', 'exists:users,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'current_stage' => ['required', Rule::in(AuditEngagement::stageOptions())],
            'objective' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'title.required' => 'Judul engagement wajib diisi.',
            'department_id.required' => 'Group Divisi wajib dipilih.',
            'department_id.exists' => 'Group Divisi harus dipilih dari daftar Group Divisi aktif.',
            'lead_auditor_id.required' => 'Lead auditor wajib dipilih.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
        ]);

        // Periode: tanggal selesai yang diisi (boleh di luar 90 hari kerja); bila kosong
        // dihitung otomatis 90 hari kerja dari tanggal mulai (Kalender Kerja)
        if (empty($validated['end_date'])) {
            try {
                $validated['end_date'] = app(WorkDayCalculator::class)
                    ->endDate($validated['start_date'], self::DURATION_WORK_DAYS)
                    ->toDateString();
            } catch (CalendarNotAvailableException $e) {
                throw ValidationException::withMessages(['start_date' => $e->getMessage()]);
            }
        }

        // Lead Auditor mengikuti tim SPT (Penyelia, Ketua Tim, Anggota Tim) bila SPT dipilih
        if (! empty($validated['spt_id'])) {
            $spt = Spt::with(['penyelia', 'ketuaTim', 'anggotaTim'])->find($validated['spt_id']);
            if (! $spt->auditTeam()->contains('id', (int) $validated['lead_auditor_id'])) {
                throw ValidationException::withMessages(['lead_auditor_id' => 'Lead auditor harus berasal dari tim SPT yang dipilih (Penyelia, Ketua Tim, atau Anggota Tim).']);
            }
        }

        return $validated;
    }

    public function show(AuditEngagement $auditEngagement): View
    {
        $auditEngagement->load(['auditPlan', 'department', 'lead', 'creator']);
        $spt = $auditEngagement->spt()->withCount(['findings', 'lhps'])->first();
        $procedureStats = $auditEngagement->procedures()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $paperStats = $auditEngagement->workingPapers()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        // Temuan engagement (DTS) — termasuk temuan lama yang hanya terhubung melalui SPT
        $findingQuery = Finding::query()->where(fn ($q) => $q->where('audit_engagement_id', $auditEngagement->id)
            ->when($spt, fn ($q) => $q->orWhere(fn ($q) => $q->whereNull('audit_engagement_id')->where('spt_id', $spt->id))));
        $findings = $findingQuery->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'CLOSED' THEN 1 ELSE 0 END) as closed, SUM(CASE WHEN tanggapan_auditee IS NOT NULL AND tanggapan_auditee <> '' THEN 1 ELSE 0 END) as responded")->first();

        return view('audit-engagements.show', [
            'engagement' => $auditEngagement,
            'spt' => $spt,
            'findingStats' => $findings,
            'procedureStats' => $procedureStats,
            'paperStats' => $paperStats,
        ]);
    }

    /** Pindahkan engagement ke tahap lain pada lifecycle. */
    public function updateStage(Request $request, AuditEngagement $auditEngagement): RedirectResponse
    {
        $validated = $request->validate([
            'current_stage' => ['required', Rule::in(AuditEngagement::stageOptions())],
        ]);

        $from = $auditEngagement->current_stage;
        $auditEngagement->update($validated);

        if ($from !== $auditEngagement->current_stage) {
            $auditEngagement->loadMissing(['lead', 'spt.penyelia', 'spt.penanggungjawab']);
            (new AuditActivity(
                'engagement',
                "Engagement masuk tahap {$auditEngagement->current_stage}",
                "{$auditEngagement->engagement_code} — {$auditEngagement->title}: {$from} → {$auditEngagement->current_stage}.",
                route('audit-engagements.show', $auditEngagement),
                important: $auditEngagement->current_stage === AuditEngagement::CLOSED,
            ))->sendTo($auditEngagement->lead, $auditEngagement->spt?->penyelia, $auditEngagement->spt?->penanggungjawab);
        }

        return back()->with('status', "Tahap {$auditEngagement->engagement_code} diperbarui: {$from} → {$auditEngagement->current_stage}.");
    }
}
