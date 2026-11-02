<?php

namespace App\Http\Controllers;

use App\Models\AuditDocument;
use App\Models\AuditEngagement;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\Finding;
use App\Models\Recommendation;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Notifications\AuditActivity;
use App\Support\RichText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Daftar Temuan Sementara (DTS, format DA-006DTS).
 */
class FindingController extends Controller
{
    /** Aksi alur DTS: [tahap asal, peran yang berwenang]. */
    private const ACTIONS = [
        'to_dts' => ['Draft DTS', 'Ketua Tim'],
        'validate' => ['DTS', 'Ketua Tim'],
        'submit_approval' => ['DTS', 'Penyelia'],
        'approve_penyelia' => ['Persetujuan DTS', 'Penyelia'],
        'approve_final' => ['Persetujuan DTS', 'Penanggungjawab'],
    ];

    public function index(): View
    {
        $findings = Finding::with(['engagement', 'department', 'directorate', 'recommendations'])->orderBy('nomor_dts')->get();

        $rows = $findings->map(fn (Finding $f) => [
            'id' => $f->id,
            'code' => $f->nomor_dts,
            'title' => $f->title,
            'engagement' => $f->engagement?->engagement_code,
            'department' => $f->department?->name ?? '-',
            'classification' => $f->classification ?: '-',
            'directorate' => $f->directorate?->label,
            'risk' => $f->risk_level,
            'pic' => $f->pic ?: '-',
            'due' => $f->target_selesai?->toDateString(),
            'status' => $f->follow_up_status,
            'stage' => $f->dts_stage,
            'url' => route('findings.show', $f),
            'edit_url' => route('findings.edit', $f),
            'delete_url' => route('findings.destroy', $f),
        ])->values();

        return view('findings.index', [
            'rows' => $rows,
            'total' => $rows->count(),
            'critical' => $rows->where('risk', 'Critical')->count(),
            'high' => $rows->where('risk', 'High')->count(),
            'counts' => collect(Finding::FOLLOW_UP_STATUSES)->mapWithKeys(fn ($s) => [$s => $rows->where('status', $s)->count()]),
            'canCreate' => Finding::creatableEngagements(request()->user())->isNotEmpty(),
        ]);
    }

    /** Draft DTS disusun Anggota Tim atau Ketua Tim SPT engagement (Administrator tetap dapat). */
    public function create(Request $request): View
    {
        abort_if(Finding::creatableEngagements($request->user())->isEmpty(), 403, 'Draft DTS hanya dapat disusun oleh Anggota Tim atau Ketua Tim pada SPT engagement.');

        $workingPaper = $request->filled('working_paper')
            ? WorkingPaper::with('engagement')->whereNull('finding_id')->find($request->query('working_paper'))
            : null;

        $finding = new Finding([
            'audit_engagement_id' => $workingPaper?->audit_engagement_id ?? $request->query('engagement'),
            'department_id' => $workingPaper?->engagement?->department_id,
            'title' => $workingPaper?->title,
            // Isian KKP berupa rich text; DTS memakai teks polos
            'kondisi' => RichText::plain($workingPaper?->kondisi),
            'kriteria' => RichText::plain($workingPaper?->kriteria),
            'sebab' => RichText::plain($workingPaper?->sebab),
            'akibat' => RichText::plain($workingPaper?->akibat),
            'rekomendasi' => RichText::plain($workingPaper?->rekomendasi),
            'severity' => 'MEDIUM',
            'assigned_to' => $workingPaper?->prepared_by ?? $request->user()->id,
        ]);

        return view('findings.form', $this->formData($finding, $workingPaper));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateFinding($request);
        $engagement = AuditEngagement::findOrFail($validated['audit_engagement_id']);
        abort_unless(Finding::canCreateFor($engagement, $request->user()), 403, 'Draft DTS hanya dapat disusun oleh Anggota Tim atau Ketua Tim pada SPT engagement.');
        $this->ensureTeamMember($engagement, $validated['assigned_to'] ?? null);
        $workingPaperId = $validated['working_paper_id'] ?? null;
        $divisionIds = $validated['division_ids'] ?? [];
        unset($validated['working_paper_id'], $validated['division_ids'], $validated['attachments'], $validated['remove_attachments']);

        $finding = new Finding($validated + [
            'spt_id' => $engagement->spt_id,
            'status' => 'DTS_DRAFT',
            'dts_stage' => 'Draft DTS',
            'created_by' => $request->user()->id,
        ]);
        $finding->setRelation('engagement', $engagement);
        $finding->logHistory('Draft DTS disusun', $request->user());
        $finding->save();
        $finding->divisions()->sync($divisionIds);
        $this->storeAttachments($finding, $request->file('attachments', []), $request->user()->id);

        if ($workingPaperId) {
            WorkingPaper::whereKey($workingPaperId)->whereNull('finding_id')->update(['finding_id' => $finding->id]);
        }

        $this->notify($finding, "Draft DTS baru ({$finding->risk_level})", 'Mohon review awal atas Draft DTS.', ['Ketua Tim'],
            important: in_array($finding->severity, ['CRITICAL', 'HIGH'], true));

        return redirect()->route('findings.show', $finding)
            ->with('status', "Temuan {$finding->nomor_dts} tersimpan sebagai Draft DTS.");
    }

    public function show(Finding $finding): View
    {
        $finding->load(['engagement.spt', 'engagement.department', 'engagement.lead', 'spt', 'department', 'directorate', 'divisions', 'assignedTo', 'createdBy',
            'recommendations', 'workingPaper', 'documents', 'attachments.uploader', 'ketuaValidator', 'penyeliaApprover', 'finalApprover']);
        $user = request()->user();

        return view('findings.show', [
            'finding' => $finding,
            'roles' => $finding->rolesOf($user),
            'canEdit' => $finding->canEdit($user),
            'holders' => collect($finding->roleHolders())->map(fn ($id) => $id ? User::find($id) : null),
            'documentFindings' => $this->documentFindings($finding),
        ]);
    }

    /** Ubah temuan: Ketua Tim & Anggota Tim selama Draft DTS / DTS, Administrator pada tahap apa pun. */
    public function edit(Request $request, Finding $finding): View
    {
        abort_unless($finding->canEdit($request->user()), 403, 'DTS hanya dapat diubah oleh Ketua Tim atau Anggota Tim selama masih Draft DTS / DTS.');

        return view('findings.form', $this->formData($finding->load(['workingPaper', 'divisions', 'attachments']), $finding->workingPaper));
    }

    public function update(Request $request, Finding $finding): RedirectResponse
    {
        abort_unless($finding->canEdit($request->user()), 403, 'DTS hanya dapat diubah oleh Ketua Tim atau Anggota Tim selama masih Draft DTS / DTS.');

        $validated = $this->validateFinding($request, $finding);
        if ($finding->engagement) {
            $this->ensureTeamMember($finding->engagement, $validated['assigned_to'] ?? null);
        }
        $divisionIds = $validated['division_ids'] ?? [];
        $removeIds = $validated['remove_attachments'] ?? [];
        // KKP sumber isi otomatis ditautkan bila temuan belum punya KKP dan KKP itu belum menjadi temuan lain
        if (! empty($validated['working_paper_id']) && ! $finding->workingPaper) {
            WorkingPaper::whereKey($validated['working_paper_id'])->whereNull('finding_id')
                ->where('audit_engagement_id', $finding->audit_engagement_id)->update(['finding_id' => $finding->id]);
        }
        unset($validated['audit_engagement_id'], $validated['working_paper_id'], $validated['division_ids'], $validated['attachments'], $validated['remove_attachments']);
        $finding->fill($validated);
        $divisionsChanged = array_filter($finding->divisions()->sync($divisionIds)) !== [];
        $removed = $removeIds ? $finding->attachments()->whereKey($removeIds)->get()->each->delete()->count() : 0;
        $added = $this->storeAttachments($finding, $request->file('attachments', []), $request->user()->id);
        $changed = $finding->isDirty() || $divisionsChanged || $removed || $added;
        if ($changed) {
            $finding->logHistory('DTS diperbarui', $request->user());
        }
        $finding->save();
        if ($changed) {
            $this->notify($finding, 'DTS diperbarui', "Diubah oleh {$request->user()->name}", ['Ketua Tim']);
        }

        return redirect()->route('findings.show', $finding)->with('status', "Temuan {$finding->nomor_dts} diperbarui.");
    }

    /** Hapus temuan (Administrator) beserta rekomendasi dan lampirannya. */
    public function destroy(Finding $finding): RedirectResponse
    {
        WorkingPaper::where('finding_id', $finding->id)->update(['finding_id' => null]);
        $finding->attachments()->get()->each->delete();
        $finding->delete();

        return redirect()->route('findings.index')->with('status', "Temuan {$finding->nomor_dts} dihapus.");
    }

    /**
     * Alur dokumen DTS:
     * Draft DTS —(Ketua Tim: review awal)→ DTS —(Ketua Tim: validasi, Penyelia: review lanjutan)→ Persetujuan DTS
     * —(Penyelia: persetujuan/rekomendasi, Penanggungjawab: persetujuan akhir)→ Persetujuan.
     * "return" mengembalikan ke Draft DTS (wajib catatan), "note" mencatat arahan tanpa mengubah tahap.
     */
    public function workflow(Request $request, Finding $finding): RedirectResponse
    {
        $finding->load(['engagement.spt', 'spt']);
        $user = $request->user();
        $validated = $request->validate([
            'action' => ['required', Rule::in([...array_keys(self::ACTIONS), 'return', 'note'])],
            'note' => ['nullable', 'string', 'max:3000'],
        ]);
        $action = $validated['action'];
        $note = $validated['note'] ?? null;
        $roles = $finding->rolesOf($user);

        if (in_array($action, ['return', 'note'], true)) {
            abort_if($roles === [], 403, 'Anda bukan anggota tim pemeriksaan temuan ini.');
            if (blank($note)) {
                throw ValidationException::withMessages(['note' => $action === 'return' ? 'Jelaskan koreksi yang diperlukan.' : 'Catatan tidak boleh kosong.']);
            }
            if ($action === 'return') {
                abort_unless(array_intersect($roles, ['Ketua Tim', 'Penyelia', 'Penanggungjawab']), 403, 'Hanya Ketua Tim, Penyelia, atau Penanggungjawab yang dapat mengembalikan DTS.');
                abort_if(in_array($finding->dts_stage, ['Draft DTS', 'Persetujuan'], true), 422, 'DTS tidak dapat dikembalikan dari tahap ini.');
                $finding->fill([
                    'dts_stage' => 'Draft DTS',
                    'ketua_validated_by' => null, 'ketua_validated_at' => null,
                    'penyelia_approved_by' => null, 'penyelia_approved_at' => null,
                ]);
                $finding->logHistory('Dikembalikan untuk perbaikan', $user, $note);
                $finding->save();
                $this->notify($finding, 'DTS dikembalikan untuk perbaikan', $note, ['Anggota Tim']);

                return back()->with('status', "{$finding->nomor_dts} dikembalikan ke Draft DTS.");
            }

            $finding->logHistory('Catatan / arahan', $user, $note);
            $finding->save();

            return back()->with('status', 'Catatan ditambahkan pada riwayat DTS.');
        }

        [$stage, $role] = self::ACTIONS[$action];
        if ($finding->dts_stage !== $stage) {
            throw ValidationException::withMessages(['action' => "Aksi tidak tersedia pada tahap {$finding->dts_stage}."]);
        }
        abort_unless(in_array($role, $roles, true), 403, "Aksi ini merupakan kewenangan {$role}.");

        switch ($action) {
            case 'to_dts':
                $finding->dts_stage = 'DTS';
                $finding->logHistory('Review awal Ketua Tim selesai — naik ke DTS', $user, $note);
                $message = ['DTS siap divalidasi', ['Anggota Tim', 'Penyelia']];
                break;

            case 'validate':
                $finding->fill(['ketua_validated_by' => $user->id, 'ketua_validated_at' => now()]);
                $finding->logHistory('DTS divalidasi Ketua Tim', $user, $note);
                $message = ['DTS telah divalidasi Ketua Tim — menunggu review lanjutan', ['Penyelia']];
                break;

            case 'submit_approval':
                if (! $finding->ketua_validated_at) {
                    throw ValidationException::withMessages(['action' => 'DTS harus divalidasi Ketua Tim sebelum diajukan untuk persetujuan.']);
                }
                if (! $finding->target_selesai) {
                    throw ValidationException::withMessages(['action' => 'Isi TARGET WAKTU (kesepakatan saat exit meeting) sebelum DTS diajukan untuk persetujuan.']);
                }
                $finding->dts_stage = 'Persetujuan DTS';
                $finding->logHistory('Review lanjutan Penyelia selesai — diajukan untuk persetujuan', $user, $note);
                $message = ['DTS menunggu persetujuan', ['Penanggungjawab', 'Ketua Tim']];
                break;

            case 'approve_penyelia':
                $finding->fill(['penyelia_approved_by' => $user->id, 'penyelia_approved_at' => now()]);
                $finding->logHistory('Disetujui / direkomendasikan Penyelia', $user, $note);
                $message = ['DTS direkomendasikan Penyelia — menunggu persetujuan akhir', ['Penanggungjawab']];
                break;

            case 'approve_final':
                if (! $finding->penyelia_approved_at) {
                    throw ValidationException::withMessages(['action' => 'Menunggu persetujuan/rekomendasi Penyelia terlebih dahulu.']);
                }
                $finding->fill([
                    'dts_stage' => 'Persetujuan',
                    'status' => in_array($finding->status, ['DTS_DRAFT', null], true) ? 'DTS_ISSUED' : $finding->status,
                    'final_approved_by' => $user->id,
                    'final_approved_at' => now(),
                ]);
                $finding->logHistory('Persetujuan akhir Penanggungjawab', $user, $note);
                $message = ['DTS disetujui — rekomendasi masuk pemantauan', ['Anggota Tim', 'Ketua Tim', 'Penyelia']];
                break;
        }

        $finding->save();

        if ($finding->dts_stage === 'Persetujuan') {
            Recommendation::createFromFinding($finding->load('department'));
        }

        $this->notify($finding, $message[0], $note, $message[1]);

        return back()->with('status', "{$finding->nomor_dts}: {$finding->dts_history[array_key_last($finding->dts_history)]['action']}.");
    }

    /** Dokumen DTS siap cetak (landscape, format DA-006DTS). */
    public function print(Finding $finding): View
    {
        $finding->load(['engagement.spt', 'spt']);

        return view('findings.print', ['finding' => $finding, 'documentFindings' => $this->documentFindings($finding)]);
    }

    /** Seluruh temuan dalam DTS yang sama (satu engagement), urut sesuai kolom NO. */
    private function documentFindings(Finding $finding): Collection
    {
        return $finding->audit_engagement_id
            ? Finding::where('audit_engagement_id', $finding->audit_engagement_id)->orderBy('id')->get()
            : collect([$finding]);
    }

    private function validateFinding(Request $request, ?Finding $finding = null): array
    {
        $fileTypes = strtoupper(implode(', ', AuditDocument::FILE_TYPES));

        return $request->validate([
            'audit_engagement_id' => [$finding ? 'nullable' : 'required', 'exists:audit_engagements,id'],
            'working_paper_id' => ['nullable', 'exists:working_papers,id'],
            'audit_funding' => ['nullable', Rule::in($this->options('findings.audit_funding', $finding?->audit_funding))],
            // Group Divisi & Direktorat: yang aktif, atau nilai yang sudah tersimpan pada temuan ini
            'department_id' => ['required', Department::selectableRule($finding?->department_id)],
            'title' => ['required', 'string', 'max:255'],
            'severity' => ['required', Rule::in(array_keys(Finding::SEVERITIES))],
            'directorate_id' => ['nullable', Rule::in(Directorate::options($finding?->directorate_id)->pluck('id')->all())],
            'division_ids' => ['nullable', 'array'],
            'division_ids.*' => ['distinct', Rule::in(Department::options($finding?->divisions->pluck('id')->all())->pluck('id')->all())],
            'classification' => ['required', Rule::in($this->options('findings.classifications', $finding?->classification))],
            'additional_field' => ['nullable', 'string', 'max:10000'],
            'attachments' => ['nullable', 'array:'.implode(',', array_keys(Finding::ATTACHMENT_SECTIONS))],
            'attachments.*' => ['array', 'max:10'],
            'attachments.*.*' => ['file', 'max:20480', 'mimes:'.implode(',', AuditDocument::FILE_TYPES)],
            'remove_attachments' => ['nullable', 'array'],
            'remove_attachments.*' => ['integer'],
            'pic' => ['required', 'string', 'max:255'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'kondisi' => ['required', 'string', 'max:10000'],
            'kriteria' => ['required', 'string', 'max:10000'],
            'sebab' => ['required', 'string', 'max:10000'],
            'akibat' => ['required', 'string', 'max:10000'],
            'rekomendasi' => ['required', 'string', 'max:10000'],
            'tanggapan_auditee' => ['nullable', 'string', 'max:10000'],
            'target_selesai' => ['nullable', 'date'],
        ], [
            'audit_engagement_id.required' => 'Engagement (judul pemeriksaan) wajib dipilih.',
            'title.required' => 'Judul temuan wajib diisi.',
            'classification.required' => 'Klasifikasi Temuan wajib dipilih.',
            'classification.in' => 'Klasifikasi Temuan tidak dikenal.',
            'audit_funding.in' => 'Audit Finding tidak dikenal.',
            'department_id.required' => 'Group Divisi wajib dipilih.',
            'department_id.exists' => 'Group Divisi harus dipilih dari daftar Group Divisi aktif.',
            'directorate_id.in' => 'Direktorat harus dipilih dari daftar Direktorat aktif.',
            'division_ids.*.in' => 'Group Divisi Terkait harus dipilih dari daftar Group Divisi aktif.',
            'attachments.*.max' => 'Maksimal 10 file per bagian.',
            'attachments.*.*.mimes' => "Lampiran harus berformat {$fileTypes}.",
            'attachments.*.*.max' => 'Ukuran lampiran maksimal 20 MB per file.',
            'pic.required' => 'PIC Group Divisi wajib diisi.',
            'kondisi.required' => 'Uraian KONDISI wajib diisi.',
            'kriteria.required' => 'Uraian KRITERIA wajib diisi.',
            'sebab.required' => 'Uraian SEBAB wajib diisi.',
            'akibat.required' => 'Uraian AKIBAT wajib diisi.',
            'rekomendasi.required' => 'REKOMENDASI wajib diisi.',
        ]);
    }

    /** Pilihan dropdown dari config + nilai tersimpan (data lama tetap valid bila daftar diubah). */
    private function options(string $key, ?string $current = null): array
    {
        return collect(config($key, []))->push($current)->filter()->unique()->values()->all();
    }

    /** Simpan lampiran form per bagian (Kondisi / Kriteria / Sebab / Komentar Pejabat) ke repositori Audit Documents. */
    private function storeAttachments(Finding $finding, array $sections, int $userId): int
    {
        $count = 0;
        foreach ($sections as $section => $files) {
            $meta = Finding::ATTACHMENT_SECTIONS[$section];
            foreach ($files as $file) {
                $document = new AuditDocument([
                    'title' => "{$finding->nomor_dts} — {$meta['label']} — ".pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                    'category' => $meta['category'],
                    'description' => "Lampiran {$meta['label']} temuan {$finding->nomor_dts}.",
                    'audit_engagement_id' => $finding->audit_engagement_id,
                    'finding_id' => $finding->id,
                    'finding_section' => $section,
                    'version' => 'v1.0',
                    'status' => 'Draft',
                    'document_date' => now(),
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $file->getSize(),
                    'uploaded_by' => $userId,
                ]);
                $document->doc_code = AuditDocument::nextCode((int) now()->year);
                $document->file_path = $file->storeAs('audit-documents', Str::lower($document->doc_code).'-'.Str::random(8).'.'.$file->getClientOriginalExtension(), AuditDocument::FILE_DISK);
                $document->save();
                $count++;
            }
        }

        return $count;
    }

    private function formData(Finding $finding, ?WorkingPaper $workingPaper): array
    {
        $engagements = AuditEngagement::with(['department', 'lead', 'spt.penyelia', 'spt.ketuaTim', 'spt.anggotaTim'])->withCount('findings')->orderByDesc('start_date')->get();
        if (! $finding->exists) {
            // Draft DTS baru: hanya engagement tempat user menjadi Anggota Tim / Ketua Tim
            $engagements = $engagements->filter(fn (AuditEngagement $e) => Finding::canCreateFor($e, request()->user()))->values();
        }

        return [
            'finding' => $finding,
            'workingPaper' => $workingPaper,
            'engagements' => $engagements,
            // Pilihan aktif + nilai yang sudah tersimpan pada temuan ini (walau sudah nonaktif)
            'departments' => Department::options($finding->department_id),
            'directorates' => Directorate::options($finding->directorate_id),
            'divisions' => Department::options($finding->exists ? $finding->divisions->pluck('id')->all() : []),
            'fundingOptions' => $this->options('findings.audit_funding', $finding->audit_funding),
            'classificationOptions' => $this->options('findings.classifications', $finding->classification),
            'auditors' => User::assignable()->orderBy('first_name')->get(),
            // Sumber isi otomatis: saat mencatat = KKP yang belum menjadi temuan; saat mengubah = seluruh KKP engagement
            'workingPapers' => WorkingPaper::with('sections')
                ->when(
                    $finding->exists,
                    fn ($query) => $query->where('audit_engagement_id', $finding->audit_engagement_id),
                    fn ($query) => $query->whereNull('finding_id')->orWhere('id', $workingPaper?->id),
                )->orderBy('wp_code')->get(),
        ];
    }

    /** Penyusun DTS harus anggota tim SPT engagement (Penyelia, Ketua Tim, Anggota Tim). */
    private function ensureTeamMember(AuditEngagement $engagement, $userId): void
    {
        if (! $userId) {
            return;
        }
        $engagement->loadMissing(['lead', 'spt.penyelia', 'spt.ketuaTim', 'spt.anggotaTim']);
        if (! $engagement->isTeamMember((int) $userId)) {
            throw ValidationException::withMessages(['assigned_to' => 'Penyusun DTS harus berasal dari tim SPT engagement (Penyelia, Ketua Tim, atau Anggota Tim).']);
        }
    }

    /** Penyelia dan Penanggungjawab selalu ikut menerima setiap notifikasi DTS. */
    private function notify(Finding $finding, string $title, ?string $note, array $roles, bool $important = false): void
    {
        $roles = array_unique([...$roles, 'Penyelia', 'Penanggungjawab']);
        $holders = $finding->roleHolders();
        $recipients = collect($roles)->flatMap(fn ($role) => $role === 'Anggota Tim'
            ? [$finding->assigned_to, $finding->created_by]
            : [$holders[$role] ?? null])
            ->filter()->unique()->map(fn ($id) => User::find($id))->filter()->all();

        (new AuditActivity(
            'finding',
            $title,
            "{$finding->nomor_dts} — {$finding->title}".($note ? " · Catatan: {$note}" : '').'.',
            route('findings.show', $finding),
            important: $important,
        ))->sendTo(...$recipients);
    }
}
