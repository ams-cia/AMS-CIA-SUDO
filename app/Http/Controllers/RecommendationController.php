<?php

namespace App\Http\Controllers;

use App\Models\Finding;
use App\Models\Recommendation;
use App\Models\User;
use App\Notifications\AuditActivity;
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
        $recommendations = Recommendation::with(['finding.department'])->orderBy('rec_code')->get();

        $counts = array_fill_keys(Recommendation::DISPLAY_STATUSES, 0);
        foreach ($recommendations as $recommendation) {
            $counts[$recommendation->display_status]++;
        }
        $total = $recommendations->count();

        return view('recommendations.index', [
            'counts' => $counts,
            'total' => $total,
            'closedRate' => $total ? (int) round($counts['Closed'] / $total * 100) : 0,
            'canCreate' => request()->user()->isAdministrator() || $this->manageableFindings(request()->user())->isNotEmpty(),
            'rows' => $recommendations->map(fn (Recommendation $r) => [
                'id' => $r->id,
                'code' => $r->rec_code,
                'finding_code' => $r->finding?->nomor_dts,
                'finding' => $r->finding?->title,
                'department' => $r->finding?->department?->name ?? '-',
                'risk' => $r->risk_level,
                'priority' => $r->priority,
                'recommendation' => $r->recommendation,
                'pic' => $r->pic,
                'target' => $r->target_date->toDateString(),
                'status' => $r->display_status,
                'url' => route('recommendations.show', $r),
                'edit_url' => route('recommendations.edit', $r),
                'delete_url' => route('recommendations.destroy', $r),
            ])->values(),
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
            important: in_array($recommendation->priority, ['Critical', 'High'], true),
        ))->sendTo($finding->assignedTo, $finding->spt?->ketuaTim);

        return redirect()->route('recommendations.show', $recommendation)
            ->with('status', "Rekomendasi {$recommendation->rec_code} berhasil dibuat.");
    }

    public function show(Recommendation $recommendation): View
    {
        $recommendation->load(['finding.department', 'finding.spt', 'finding.workingPaper', 'finding.recommendations', 'documents.uploader', 'closer', 'creator']);

        return view('recommendations.show', [
            'recommendation' => $recommendation,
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
            'previewCode' => $recommendation->rec_code ?? Recommendation::nextCode((int) now()->year),
        ];
    }
}
