<?php

namespace App\Http\Controllers;

use App\Models\Finding;
use App\Models\Recommendation;
use App\Models\User;
use App\Notifications\AuditActivity;
use App\Support\Overdue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Recommendations — rekomendasi audit atas temuan (DTS) dan pemantauan tindak lanjutnya.
 */
class RecommendationController extends Controller
{
    private const ONLY_PENYELIA = 'MTL (rekomendasi) disusun oleh Penyelia SPT selama LHP belum disetujui Penanggungjawab.';

    public function index(): View
    {
        $user = request()->user();
        $recommendations = Recommendation::with(['finding.department.directorate', 'finding.divisions.directorate', 'finding.directorate', 'finding.directorates',
            'finding.engagement.spt.anggotaTim', 'finding.engagement.spt.auditPlan', 'finding.engagement.procedures', 'finding.spt.anggotaTim', 'finding.spt.auditPlan'])
            ->orderBy('rec_code')->get();
        // Kelompok = audit (engagement / DTS) temuan, sama dengan pengelompokan menu DTS
        $groupOf = fn (Recommendation $r) => $r->finding?->audit_engagement_id ? 'e'.$r->finding->audit_engagement_id : ($r->finding ? 'f'.$r->finding_id : 'r'.$r->id);

        $counts = array_fill_keys(Recommendation::DISPLAY_STATUSES, 0);
        foreach ($recommendations as $recommendation) {
            $counts[$recommendation->display_status]++;
        }
        $total = $recommendations->count();
        $openable = Finding::visibleTo($user)->pluck('id')->flip(); // tautan DTS hanya bagi nama di SPT temuan
        $departments = $recommendations->pluck('finding.department')->filter()->unique('id')->sortBy('name')->values();

        return view('recommendations.index', [
            'counts' => $counts,
            'total' => $total,
            'closedRate' => $total ? (int) round($counts['Closed'] / $total * 100) : 0,
            'priorityCounts' => $recommendations->countBy('priority'),
            'divisions' => $departments,
            'canCreate' => $user->isAdministrator() || $this->manageableFindings($user)->isNotEmpty(),
            'groups' => $this->auditGroups($recommendations, $groupOf, $user),
            'rows' => $recommendations->map(fn (Recommendation $r) => [
                'id' => $r->id,
                'group' => $groupOf($r),
                'code' => $r->rec_code,
                'finding_code' => $r->finding?->nomor_dts,
                'finding' => $r->finding?->title,
                // Temuan dari Matriks Tindak Lanjut Laporan (isian bebas Penyelia)
                'temuan' => $r->temuan,
                'finding_url' => $r->finding && $openable->has($r->finding_id) ? route('findings.show', $r->finding) : null,
                'department' => $r->finding?->department?->name ?? '-',
                'department_id' => $r->finding?->department?->id,
                'department_code' => $r->finding?->department?->code,
                'target_display' => $r->target_date->locale('id')->translatedFormat('d M Y'),
                // Sisa hari menuju target (negatif = lewat); tidak ditampilkan bila sudah Closed
                'days_left' => $r->display_status === 'Closed' ? null : (int) today()->diffInDays($r->target_date, false),
                'due_label' => $r->display_status === 'Closed' ? null : Overdue::dueLabel($r->target_date),
                'risk' => $r->risk_level,
                'priority' => $r->priority,
                'recommendation' => $r->recommendation,
                'pic' => $r->pic,
                // Halaman utama hanya menampilkan kode (UIC & Direktorat); nama lengkap ada di detail / tooltip
                'pic_code' => $r->finding?->uicCodes() ?: null,
                'directorate_code' => $r->finding?->directorateCodes() ?: null,
                'directorate' => $r->finding?->directorateLabels() ?: null,
                'target' => $r->target_date->toDateString(),
                'status' => $r->display_status,
                'url' => route('recommendations.show', $r),
                'edit_url' => route('recommendations.edit', $r),
                'delete_url' => route('recommendations.destroy', $r),
            ])->values(),
        ]);
    }

    /**
     * Baris utama daftar rekomendasi: satu baris per audit — ID Recommendations (REC-YYYY-NNN), Judul Audit (perihal SPT); rekomendasinya
     * dibuka / ditutup di bawahnya. Audit dari SPT tempat user terlibat paling atas, lalu tahun & nomor terbaru.
     */
    private function auditGroups(Collection $recommendations, \Closure $groupOf, User $user): Collection
    {
        return $recommendations->groupBy($groupOf)->map(function (Collection $group, string $key) use ($user) {
            $finding = $group->first()->finding;
            $engagement = $finding?->engagement;
            $spt = $engagement?->spt ?? $finding?->spt;
            $dts = $engagement ? Finding::documentNumber($engagement) : ($finding?->nomor_dts ?? '-');
            $roles = $spt ? array_values(array_diff($spt->rolesOf($user), ['Pembuat SPT'])) : [];

            return [
                'id' => $key,
                // ID Recommendations = nomor audit rekomendasi (REC-2026-001); tiap rekomendasi REC-2026-001-01, -02, ...
                'code' => Recommendation::groupCode($group->min('rec_code')) ?? '-',
                'dts' => $dts,
                'year' => preg_match('/^DTS-(\d{4})-/', (string) $dts, $m) ? $m[1] : (string) ($spt?->listYear() ?? ''),
                'title' => $spt?->perihal ?: ($engagement?->title ?: ($engagement?->audit_program_title ?? $finding?->title ?? '-')),
                'spt' => $spt?->nomor_surat,
                'engagement' => $engagement?->engagement_code,
                'roles' => $roles,
                'mine' => $roles !== [],
                'url' => preg_match('/^REC-\d{4}-\d{3}$/', (string) Recommendation::groupCode($group->min('rec_code')))
                    ? route('recommendations.audit', Recommendation::groupCode($group->min('rec_code'))) : null,
            ];
        })->sort(fn ($a, $b) => [! $a['mine'], $b['year'], $b['code']] <=> [! $b['mine'], $a['year'], $a['code']])->values();
    }

    /** Detail seluruh rekomendasi satu audit (REC-YYYY-NNN): ringkasan audit + setiap sub rekomendasi (REC-YYYY-NNN-NN). */
    public function audit(string $code): View
    {
        $recommendations = Recommendation::with(['finding.department.directorate', 'finding.divisions.directorate', 'finding.directorate', 'finding.directorates',
            'finding.engagement.spt', 'finding.engagement.department', 'finding.spt', 'finding.workingPaper', 'documents', 'creator'])
            ->where('rec_code', 'like', $code.'-%')->orderBy('rec_code')->get();
        abort_if($recommendations->isEmpty(), 404);

        $finding = $recommendations->first()->finding;
        $engagement = $finding?->engagement;
        $spt = $engagement?->spt ?? $finding?->spt;
        $counts = array_fill_keys(Recommendation::DISPLAY_STATUSES, 0);
        foreach ($recommendations as $recommendation) {
            $counts[$recommendation->display_status]++;
        }
        $user = request()->user();

        return view('recommendations.audit', [
            'code' => $code,
            'recommendations' => $recommendations,
            'counts' => $counts,
            'closedRate' => (int) round($counts['Closed'] / $recommendations->count() * 100),
            'title' => $spt?->perihal ?: ($engagement?->title ?: ($finding?->title ?? '-')),
            'spt' => $spt,
            'engagement' => $engagement,
            'dts' => $engagement ? Finding::documentNumber($engagement) : $finding?->nomor_dts,
            'dtsUrl' => $finding?->isVisibleTo($user) ? route('findings.show', $engagement ? [$finding, 'scope' => 'dts'] : $finding) : null,
            'department' => $engagement?->department?->name ?? $finding?->department?->name,
            'canEdit' => $recommendations->mapWithKeys(fn (Recommendation $r) => [$r->id => Recommendation::canManageFor($r->finding, $user)]),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->isAdministrator() || $this->manageableFindings($request->user())->isNotEmpty(), 403, self::ONLY_PENYELIA);

        return view('recommendations.form', $this->formData(new Recommendation([
            'finding_id' => $request->query('finding'),
            'status' => 'Open',
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateRecommendation($request);
        abort_unless(Recommendation::canManageFor(Finding::find($validated['finding_id']), $request->user()), 403, self::ONLY_PENYELIA);

        $recommendation = new Recommendation($validated);
        $recommendation->created_by = $request->user()->id;
        $recommendation->started_at = $validated['status'] === 'In Progress' ? now() : null;
        $recommendation->save();

        $finding = $recommendation->finding->load(['assignedTo', 'spt.ketuaTim']);
        (new AuditActivity(
            'followup',
            'Rekomendasi baru untuk dipantau',
            "{$recommendation->rec_code} atas {$finding->nomor_dts} — PIC {$recommendation->pic}, target {$recommendation->target_date->format('Y-m-d')}.",
            route('recommendations.show', $recommendation),
            important: $recommendation->priority === 'High',
        ))->sendTo($finding->assignedTo, $finding->spt?->ketuaTim);

        return redirect()->route('recommendations.show', $recommendation)
            ->with('status', "Rekomendasi {$recommendation->rec_code} berhasil dibuat.");
    }

    public function show(Recommendation $recommendation): View
    {
        $recommendation->load(['finding.department.directorate', 'finding.divisions.directorate', 'finding.directorate', 'finding.directorates', 'finding.spt', 'finding.workingPaper', 'finding.recommendations', 'documents.uploader', 'closer', 'creator']);

        return view('recommendations.show', [
            'recommendation' => $recommendation,
            // Kartu DTS & KKP dapat dibuka hanya oleh nama di SPT temuan
            'canOpenAudit' => (bool) $recommendation->finding?->isVisibleTo(request()->user()),
            'canEdit' => Recommendation::canManageFor($recommendation->finding, request()->user()),
        ]);
    }

    /** Ubah rekomendasi: Penyelia SPT selama LHP belum disetujui; Administrator kapan saja, termasuk yang sudah Closed. */
    public function edit(Recommendation $recommendation): View
    {
        abort_unless(Recommendation::canManageFor($recommendation->finding, request()->user()), 403, self::ONLY_PENYELIA);

        return view('recommendations.form', $this->formData($recommendation));
    }

    public function update(Request $request, Recommendation $recommendation): RedirectResponse
    {
        abort_unless(Recommendation::canManageFor($recommendation->finding, $request->user()), 403, self::ONLY_PENYELIA);
        $validated = $this->validateRecommendation($request, $recommendation);
        unset($validated['finding_id'], $validated['status']);
        $recommendation->update($validated);

        return redirect()->route('recommendations.show', $recommendation)
            ->with('status', "Rekomendasi {$recommendation->rec_code} diperbarui.");
    }

    /** Hapus rekomendasi (Administrator). Dokumen terkait tetap tersimpan di Audit Documents. */
    public function destroy(Recommendation $recommendation): RedirectResponse
    {
        $finding = $recommendation->finding;
        $recommendation->delete();

        // Status temuan mengikuti rekomendasi yang tersisa
        $remaining = $finding?->recommendations()->first();
        $remaining?->syncFinding();

        return redirect()->route('recommendations.index')->with('status', "Rekomendasi {$recommendation->rec_code} dihapus.");
    }

    /**
     * Open → In Progress (mulai tindak lanjut) → Closed (verifikasi, wajib catatan penyelesaian);
     * Closed → In Progress (dibuka kembali, wajib alasan).
     */
    public function updateStatus(Request $request, Recommendation $recommendation): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(Recommendation::STATUSES))],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);
        $from = $recommendation->status;
        $to = $validated['status'];
        $note = $validated['note'] ?? null;

        $allowed = ['Open' => ['In Progress', 'Closed'], 'In Progress' => ['Closed'], 'Closed' => ['In Progress']];
        if (! in_array($to, $allowed[$from] ?? [], true)) {
            throw ValidationException::withMessages(['status' => "Status tidak dapat diubah dari {$from} ke {$to}."]);
        }

        if ($to === 'Closed' && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Jelaskan bukti / hasil verifikasi penyelesaian rekomendasi.']);
        }
        if ($from === 'Closed' && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Jelaskan alasan rekomendasi dibuka kembali.']);
        }

        match ($to) {
            'In Progress' => $recommendation->fill([
                'status' => 'In Progress',
                'started_at' => $recommendation->started_at ?? now(),
                'progress_note' => $note ?? $recommendation->progress_note,
                'closed_at' => null,
                'closed_by' => null,
            ]),
            'Closed' => $recommendation->fill([
                'status' => 'Closed',
                'closed_at' => now(),
                'closed_by' => $request->user()->id,
                'closure_note' => $note,
            ]),
            default => null,
        };
        $recommendation->save();

        $finding = $recommendation->finding->load(['assignedTo', 'createdBy']);
        (new AuditActivity(
            'followup',
            "Rekomendasi {$recommendation->rec_code}: {$from} → {$to}",
            "{$finding->nomor_dts} — {$finding->title}.",
            route('recommendations.show', $recommendation),
        ))->sendTo($finding->assignedTo, $finding->createdBy);

        return back()->with('status', "Status {$recommendation->rec_code}: {$from} → {$to}.");
    }

    private function validateRecommendation(Request $request, ?Recommendation $recommendation = null): array
    {
        return $request->validate([
            'finding_id' => [$recommendation ? 'nullable' : 'required', 'exists:findings,id'],
            'recommendation' => ['required', 'string', 'max:5000'],
            'priority' => ['required', Rule::in(Recommendation::LEVELS)],
            'pic' => ['required', 'string', 'max:255'],
            'target_date' => ['required', 'date'],
            'status' => [$recommendation ? 'nullable' : 'required', Rule::in(['Open', 'In Progress'])],
            'action_plan' => ['nullable', 'string', 'max:5000'],
        ], [
            'finding_id.required' => 'Finding terkait wajib dipilih.',
            'recommendation.required' => 'Isi rekomendasi wajib diisi.',
            'pic.required' => 'PIC (penanggung jawab Group Divisi) wajib diisi.',
            'target_date.required' => 'Target penyelesaian wajib diisi.',
        ]);
    }

    /** Temuan yang rekomendasinya (MTL) boleh disusun user sebagai Penyelia SPT. */
    private function manageableFindings(User $user): Collection
    {
        return Finding::with(['spt', 'engagement.spt'])->get()
            ->filter(fn (Finding $finding) => Recommendation::canManageFor($finding, $user))->values();
    }

    private function formData(Recommendation $recommendation): array
    {
        $findings = Finding::with('department')->withCount('recommendations')->orderByDesc('id')->get();
        if (! $recommendation->exists && ! request()->user()->isAdministrator()) {
            // Penyelia: hanya temuan SPT-nya yang LHP-nya belum disetujui
            $findings = $findings->whereIn('id', $this->manageableFindings(request()->user())->pluck('id'))->values();
        }

        return [
            'recommendation' => $recommendation,
            'findings' => $findings,
            'previewCode' => $recommendation->rec_code ?? Recommendation::nextCode((int) now()->year, $recommendation->finding_id ? (int) $recommendation->finding_id : null),
        ];
    }
}
