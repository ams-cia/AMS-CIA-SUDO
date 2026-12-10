<?php

namespace App\Http\Controllers;

use App\Models\AuditDocument;
use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\Spt;
use App\Notifications\AuditActivity;
use App\Support\RichText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Audit Program: prosedur audit, pengujian, dan dokumentasi hasil per engagement.
 */
class AuditProgramController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        // Audit Program yang melibatkan user (peran pada SPT engagement-nya atau auditor pelaksana) paling atas,
        // lalu tahun terbaru (kode APR-<tahun>-<nomor>), nomor terbaru di atas
        $procedures = AuditProcedure::with(['engagement.spt.anggotaTim', 'engagement.spt.auditPlan', 'engagement.spt.ketuaTim', 'engagement.spt.penyelia', 'auditor', 'auditors'])
            ->visibleTo($user)
            ->orderByDesc('procedure_code')
            ->get();
        $meta = $procedures->mapWithKeys(function (AuditProcedure $p) use ($user) {
            $roles = $p->engagement?->spt ? $p->engagement->spt->rolesOf($user) : [];
            if ($p->isAssigned($user) && ! in_array('Anggota Tim', $roles, true) && ! in_array('Ketua Tim', $roles, true)) {
                $roles[] = 'Auditor Pelaksana';
            }
            $year = preg_match('/^APR-(\d{4})-/', (string) $p->procedure_code, $m) ? (int) $m[1] : (int) ($p->engagement?->start_date?->year ?? 0);

            return [$p->id => ['roles' => array_values(array_diff($roles, ['Pembuat SPT'])), 'year' => $year]];
        });
        $procedures = $procedures->sort(fn (AuditProcedure $a, AuditProcedure $b) => [$meta[$a->id]['roles'] === [], $meta[$b->id]['year'], $b->procedure_code]
            <=> [$meta[$b->id]['roles'] === [], $meta[$a->id]['year'], $a->procedure_code])->values();

        $counts = array_fill_keys(array_keys(AuditProcedure::STATUSES), 0);
        foreach ($procedures as $procedure) {
            $counts[$procedure->status]++;
        }

        $total = $procedures->count();
        $done = $counts['Completed'] + $counts['Penyelia Reviewed'] + $counts['Reviewed'];

        return view('audit-program.index', [
            'counts' => $counts,
            'total' => $total,
            'done' => $done,
            'completion' => $total ? (int) round($done / $total * 100) : 0,
            'engagements' => AuditEngagement::openTo($user)->orderBy('engagement_code')->get(['id', 'engagement_code', 'title']),
            'selectedEngagement' => (string) $request->query('engagement', ''),
            // Tombol "Tambah Prosedur": hanya Ketua Tim pada salah satu SPT engagement
            'canCreate' => AuditProcedure::creatableSpts($request->user())->exists(),
            'rows' => $procedures->map(fn (AuditProcedure $p) => [
                'id' => $p->id,
                'code' => $p->procedure_code,
                'year' => (string) $meta[$p->id]['year'],
                'roles' => $meta[$p->id]['roles'],
                'mine' => $meta[$p->id]['roles'] !== [],
                'spt' => $p->engagement?->spt?->nomor_surat,
                'ketua_tim' => $p->engagement?->spt?->ketuaTim?->name,
                'penyelia' => $p->engagement?->spt?->penyelia?->name,
                // Tombol "Buat" (di sebelah Detail): Ketua Tim SPT membuka form isi Audit Program
                'fill_url' => $p->canFill($user) ? route('audit-programs.edit', $p) : null,
                // Tindakan yang ditunggu dari user login pada baris ini
                'action' => match (true) {
                    $p->canStart($user) && $p->isKetuaTimFor($user) => 'Siap dimulai oleh Anda',
                    $p->status === 'Completed' && $p->canPenyeliaReview($user) => 'Menunggu review Anda',
                    $p->status === 'Penyelia Reviewed' && $p->canFinalReview($user) && $p->isPenanggungjawab($user) => 'Menunggu persetujuan Anda',
                    $p->status === 'Reviewed' && ! $p->isSigned() && $p->canUploadSigned($user) && $p->isKetuaTimFor($user) => 'Unggah AP bertanda tangan',
                    default => null,
                },
                'engagement_id' => (string) $p->audit_engagement_id,
                'engagement' => $p->engagement?->engagement_code,
                // Judul Audit = Perihal / Judul Audit pada SPT (bukan Sasaran Pemeriksaan); Sasaran tampil sebagai keterangan
                'title' => $p->engagement?->spt?->perihal ?: ($p->engagement?->title ?: $p->area),
                'area' => $p->area,
                'scope' => $p->plainText('scope'),
                'auditor' => $p->auditor_names,
                'status' => $p->status,
                // Label & gaya badge: Completed (di tengah alur) tampil sebagai Submitted; Completed = AP bertanda tangan diunggah
                'status_label' => $p->status_label,
                'status_key' => $p->isSigned() ? 'Signed' : $p->status,
                // Kolom "AP Bertanda Tangan": diunggah Ketua Tim SPT setelah disetujui Penanggungjawab
                'approved' => $p->status === 'Reviewed',
                'signed_url' => $p->isSigned() ? route('audit-programs.signed', $p) : null,
                'signed_name' => $p->signed_file_name,
                'signed_at' => $p->signed_uploaded_at?->locale('id')->translatedFormat('d M Y H:i'),
                'can_upload' => $p->canUploadSigned($user),
                'upload_url' => route('audit-programs.signed.store', $p),
                'wp' => $p->working_paper_code,
                'url' => route('audit-programs.show', $p),
                'edit_url' => route('audit-programs.edit', $p),
                'delete_url' => route('audit-programs.destroy', $p),
            ])->values(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        // Dibuka dari SPT: harus SPT yang sudah disetujui dan user Ketua Tim-nya
        if ($request->filled('spt')) {
            $spt = Spt::findOrFail($request->query('spt'));
            abort_unless($spt->status === 'APPROVED', 403, 'Audit Program dapat dibuat setelah SPT disetujui (APPROVED) oleh Penanggungjawab.');
            abort_unless(AuditProcedure::isKetuaTimOf($spt, $user), 403, 'Audit Program hanya dapat dibuat oleh Ketua Tim pada SPT engagement.');
            abort_if(AuditProcedure::existsForSpt($spt), 403, 'SPT ini sudah memiliki Audit Program; Audit Program tidak dapat dibuat untuk kedua kalinya.');
        }
        // SPT yang sudah disetujui tetapi belum punya engagement: engagement-nya dibuat otomatis dari SPT
        AuditProcedure::creatableSpts($user)->get()->each(fn (Spt $spt) => AuditEngagement::ensureForSpt($spt, $user));

        // Hanya engagement yang SPT-nya (sudah disetujui) menetapkan user sebagai Ketua Tim
        $engagements = $this->formEngagements()->filter(fn (AuditEngagement $e) => AuditProcedure::canCreateFor($e, $request->user()))->values();
        abort_if($engagements->isEmpty(), 403, 'Audit Program hanya dapat dibuat oleh Ketua Tim pada SPT engagement.');
        // Dibuka dari SPT (?spt=): engagement SPT tersebut langsung terpilih
        $selected = $request->filled('spt')
            ? $engagements->firstWhere('spt_id', (int) $request->query('spt'))
            : $engagements->firstWhere('id', (int) $request->query('engagement'));

        // Pratinjau ID Prosedur & KKP: nomor berikutnya per tahun engagement
        $nextNumbers = $engagements->pluck('start_date')->map(fn ($date) => $date->year)->push(now()->year)->unique()
            ->mapWithKeys(fn ($year) => [$year => AuditProcedure::nextNumber($year)]);

        return view('audit-program.create', [
            'engagements' => $engagements,
            'selectedEngagement' => $selected,
            'nextNumbers' => $nextNumbers,
            'sync' => $this->syncData($engagements),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$validated, $auditorIds, $engagement] = $this->validated($request);
        abort_if($engagement->spt && AuditProcedure::isKetuaTimOf($engagement->spt, $request->user()) && AuditProcedure::existsForSpt($engagement->spt), 403, 'SPT ini sudah memiliki Audit Program; Audit Program tidak dapat dibuat untuk kedua kalinya.');
        abort_unless(AuditProcedure::canCreateFor($engagement, $request->user()), 403, 'Audit Program hanya dapat dibuat oleh Ketua Tim pada SPT engagement.');
        $validated['status'] = 'Not Started';
        $validated['created_by'] = $request->user()->id;
        $validated += ['method' => '', 'methods' => []]; // kolom lama wajib terisi

        $procedure = new AuditProcedure($validated);
        $procedure->setRelation('engagement', $engagement);
        $procedure->save();
        $procedure->auditors()->sync($auditorIds);
        $this->attachFiles($procedure, $request->file('files', []), $request->user()->id);

        (new AuditActivity(
            'pka',
            'Prosedur audit ditugaskan kepada Anda',
            "{$procedure->procedure_code} — {$procedure->area} ({$procedure->engagement->engagement_code}). Kertas kerja: {$procedure->working_paper_code}.",
            route('audit-programs.show', $procedure),
        ))->sendTo(...$procedure->auditors()->get());

        // Penanggungjawab, Penyelia, dan Ketua Tim SPT mengetahui Audit Program yang baru disusun
        (new AuditActivity(
            'pka',
            'Audit Program baru disusun',
            "{$procedure->procedure_code} — {$procedure->area} ({$procedure->engagement->engagement_code}) disusun oleh {$request->user()->name}.",
            route('audit-programs.show', $procedure),
        ))->sendTo($this->supervisors($procedure)->reject(fn ($user) => $procedure->auditors->contains('id', $user->id)));

        return redirect()->route('audit-programs.show', $procedure)
            ->with('status', "Prosedur {$procedure->procedure_code} berhasil ditambahkan ({$procedure->working_paper_code}).");
    }

    /** Ubah prosedur (Ketua Tim SPT engagement atau Administrator) memakai form yang sama dengan penambahan prosedur. */
    public function edit(Request $request, AuditProcedure $auditProgram): View
    {
        abort_unless($auditProgram->canEdit($request->user()), 403, 'Audit Program sudah disetujui (Approved) Penanggung Jawab sehingga tidak dapat diubah lagi oleh Ketua Tim.');
        $auditProgram->load('auditors');
        $engagements = $this->formEngagements();

        return view('audit-program.create', [
            'procedure' => $auditProgram,
            'engagements' => $engagements,
            'selectedEngagement' => $engagements->firstWhere('id', $auditProgram->audit_engagement_id),
            'nextNumbers' => collect(),
            'sync' => $this->syncData($engagements),
        ]);
    }

    public function update(Request $request, AuditProcedure $auditProgram): RedirectResponse
    {
        abort_unless($auditProgram->canEdit($request->user()), 403, 'Audit Program sudah disetujui (Approved) Penanggung Jawab sehingga tidak dapat diubah lagi oleh Ketua Tim.');
        // Engagement tetap: ID Prosedur & KKP mengikuti engagement asal
        $request->merge(['audit_engagement_id' => $auditProgram->audit_engagement_id]);
        [$validated, $auditorIds] = $this->validated($request);

        $auditProgram->update($validated);
        $auditProgram->auditors()->sync($auditorIds);
        // Posisi highlight komentar tinjauan mengikuti teks terbaru
        $auditProgram->comments()->whereNotNull('section')->get()
            ->each(fn ($comment) => $comment->reanchor((string) $auditProgram->sectionText($comment->section)));
        $this->attachFiles($auditProgram, $request->file('files', []), $request->user()->id);

        return redirect()->route('audit-programs.show', $auditProgram)
            ->with('status', "Prosedur {$auditProgram->procedure_code} berhasil diperbarui.");
    }

    /** Hapus prosedur (Administrator). Ditolak bila kertas kerjanya sudah disusun. */
    public function destroy(AuditProcedure $auditProgram): RedirectResponse
    {
        if ($auditProgram->workingPaper()->exists()) {
            return back()->with('error', "Prosedur {$auditProgram->procedure_code} sudah memiliki kertas kerja {$auditProgram->working_paper_code} sehingga tidak dapat dihapus. Hapus kertas kerjanya terlebih dahulu.");
        }

        $auditProgram->delete();

        return redirect()->route('audit-programs.index')->with('status', "Prosedur {$auditProgram->procedure_code} dihapus.");
    }

    /** Pihak yang mengawasi Audit Program: Penanggungjawab, Penyelia, dan Ketua Tim SPT (atau Lead Auditor engagement). */
    private function supervisors(AuditProcedure $procedure): Collection
    {
        $engagement = $procedure->engagement;
        $engagement->loadMissing(['lead', 'spt.penanggungjawab', 'spt.penyelia', 'spt.ketuaTim']);

        return collect([$engagement->spt?->penanggungjawab, $engagement->spt?->penyelia, $engagement->spt?->ketuaTim ?? $engagement->lead])
            ->filter()->unique('id')->values();
    }

    /** Engagement pilihan form beserta SPT, tim, dan prosedur yang sudah ada. */
    private function formEngagements(): Collection
    {
        return AuditEngagement::openTo(request()->user())->with([
            'department', 'lead', 'procedures',
            'spt.penanggungjawab', 'spt.penyelia', 'spt.ketuaTim', 'spt.anggotaTim',
        ])->orderByDesc('start_date')->get();
    }

    /**
     * Informasi SPT yang disinkronkan ke form saat engagement dipilih (sama dengan form KKP):
     * No. SPT, Perihal, Periode Audit, Menimbang, seluruh petugas audit, dan prosedur AP yang sudah ada.
     */
    private function syncData(Collection $engagements): Collection
    {
        return $engagements->mapWithKeys(function (AuditEngagement $engagement) {
            $info = WorkingPaperController::syncInfo($engagement);
            if ($info['spt']) {
                $info['spt'] += ['subject' => $engagement->spt->perihal, 'url' => route('spt.show', $engagement->spt)];
            }
            // Tanggal Pelaksanaan bawaan: PKPT 90 / Desk Audit 30 hari kerja dari tanggal mulai SPT
            $execution = AuditProcedure::defaultExecution($engagement->spt);
            $info['execution'] = [
                'start' => $execution['start']?->toDateString(),
                'end' => $execution['end']?->toDateString(),
                'work_days' => $execution['work_days'],
                'warning' => $execution['warning'],
            ];

            return [$engagement->id => $info];
        });
    }

    /**
     * Auditor pelaksana Audit Program = tim pelaksana pada SPT engagement (Ketua Tim lebih dulu, lalu Anggota Tim).
     * Pemilihan anggota tim dilakukan di menu SPT. Tanpa SPT: Lead Auditor engagement.
     *
     * @return array<int, int>
     */
    public static function sptAuditorIds(AuditEngagement $engagement): array
    {
        $spt = $engagement->spt;
        $ids = $spt ? collect([$spt->ketuaTim?->id])->merge($spt->anggotaTim->pluck('id')) : collect();
        if ($ids->filter()->isEmpty()) {
            $ids = collect([$engagement->lead_auditor_id]);
        }

        return $ids->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Validasi tambah & ubah prosedur.
     *
     * @return array{0: array<string, mixed>, 1: array<int, int>, 2: AuditEngagement}
     */
    private function validated(Request $request): array
    {
        // Isian editor rich text: HTML dibersihkan dulu (isi kosong "<p></p>" menjadi null sehingga "wajib" tetap berlaku)
        static::cleanRichInput($request);

        $validated = $request->validate([
            'audit_engagement_id' => ['required', 'exists:audit_engagements,id'],
            'area' => ['required', 'string', 'max:255'],
            'objective' => ['required', 'string', 'max:50000'],
            'scope' => ['nullable', 'string', 'max:50000'],
            'risk_identification' => ['nullable', 'string', 'max:50000'],
            'steps' => ['nullable', 'string', 'max:5000'],
            'preliminary_steps' => ['nullable', 'string', 'max:5000'],
            'audit_period' => ['nullable', 'string', 'max:255'],
            // Tanggal Pelaksanaan Audit Program (bawaan PKPT 90 / Desk Audit 30 hari kerja dari mulai SPT)
            'execution_start' => ['nullable', 'date'],
            'execution_end' => ['nullable', 'date', 'after_or_equal:execution_start'],
            // Pelaksana (checklist) / Waktu / Keterangan per baris & per butir; dirapikan oleh normalizeRows()
            'program_rows' => ['nullable', 'array:'.implode(',', array_keys(AuditProcedure::PROGRAM_ROWS))],
            'program_rows.*.items.*.text' => ['nullable', 'string', 'max:30000'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['file', 'max:20480', 'mimes:'.implode(',', AuditDocument::FILE_TYPES)],
            'result' => ['nullable', 'string', 'max:20000'],
            // Metode & Sampel tidak lagi diisi di form (data lama tetap tersimpan)
            'methods' => ['nullable', 'array'],
            'methods.*' => ['required', Rule::in(array_keys(AuditProcedure::METHODS))],
            'sample_type' => ['nullable', Rule::in(array_keys(AuditProcedure::SAMPLE_TYPES))],
            'sample_size' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ], [
            'audit_engagement_id.required' => 'Engagement wajib dipilih.',
            'area.required' => 'Judul audit wajib diisi.',
            'execution_end.after_or_equal' => 'Tanggal selesai pelaksanaan tidak boleh sebelum tanggal mulai.',
            'objective.required' => 'Tujuan pemeriksaan wajib diisi.',
            'program_rows.*.items.*.text.max' => 'Teks satu butir langkah kerja terlalu panjang.',
            'files.*.mimes' => 'File pendukung harus berformat '.strtoupper(implode(', ', AuditDocument::FILE_TYPES)).'.',
            'files.*.max' => 'Ukuran file pendukung maksimal 20 MB.',
        ]);

        // Auditor pelaksana tidak dipilih di Audit Program: mengikuti tim pada SPT (Ketua Tim + Anggota Tim)
        $engagement = AuditEngagement::with(['lead', 'spt.penyelia', 'spt.ketuaTim', 'spt.anggotaTim'])->find($validated['audit_engagement_id']);
        $auditorIds = static::sptAuditorIds($engagement);
        unset($validated['files']);
        if (array_key_exists('program_rows', $validated)) {
            $validated['program_rows'] = static::normalizeRows((array) $validated['program_rows']);
            // Kolom teks lama mengikuti butir (dipakai modul lain & data lama)
            foreach (AuditProcedure::STEP_ROWS as $row => $column) {
                $items = $validated['program_rows'][$row]['items'] ?? [];
                if ($items !== []) {
                    $validated[$column] = collect($items)->map(fn ($item, $i) => ($i + 1).'. '.RichText::plain($item['text']))->implode("\n");
                }
            }
        }
        $validated['auditor_id'] = $auditorIds[0] ?? $request->user()->id;   // auditor utama (Ketua Tim SPT)

        if (empty($validated['methods'])) {
            unset($validated['methods']);
        } else {
            $validated['methods'] = array_values(array_unique($validated['methods']));
            $validated['method'] = implode(', ', $validated['methods']);
        }
        if (empty($validated['sample_type'])) {
            unset($validated['sample_type'], $validated['sample_size']);
        } elseif ($validated['sample_type'] === 'Population') {
            $validated['sample_size'] = null;
        }

        return [$validated, $auditorIds, $engagement];
    }

    /** Tambah dokumen / file pendukung sesuai AP (Ketua Tim SPT engagement atau Administrator). */
    public function uploadDocuments(Request $request, AuditProcedure $auditProgram): RedirectResponse
    {
        $user = $request->user();
        abort_unless($auditProgram->canUploadDocuments($user), 403);

        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', 'max:20480', 'mimes:'.implode(',', AuditDocument::FILE_TYPES)],
        ], [
            'files.required' => 'Pilih file yang akan diunggah.',
            'files.*.mimes' => 'File pendukung harus berformat '.strtoupper(implode(', ', AuditDocument::FILE_TYPES)).'.',
            'files.*.max' => 'Ukuran file pendukung maksimal 20 MB.',
        ]);

        $count = $this->attachFiles($auditProgram, $request->file('files'), $user->id);

        return back()->with('status', "{$count} dokumen pendukung diunggah ke {$auditProgram->procedure_code}.");
    }

    /** Simpan file pendukung AP ke repositori Audit Documents (kategori Audit Evidence). */
    private function attachFiles(AuditProcedure $procedure, array $files, int $userId): int
    {
        foreach ($files as $file) {
            $document = new AuditDocument([
                'title' => $procedure->procedure_code.' — '.pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'category' => 'Audit Evidence',
                'description' => "Dokumen pendukung AP {$procedure->procedure_code} ({$procedure->area}).",
                'audit_engagement_id' => $procedure->audit_engagement_id,
                'audit_procedure_id' => $procedure->id,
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
        }

        return count($files);
    }

    public function show(AuditProcedure $auditProgram): View
    {
        $auditProgram->load(['engagement.department', 'engagement.lead', 'engagement.spt.penanggungjawab', 'engagement.spt.penyelia', 'engagement.spt.ketuaTim',
            'auditor', 'auditors', 'reviewer', 'penyeliaReviewer', 'signedUploader', 'creator', 'documents.uploader', 'workingPaper']);
        $user = request()->user();

        return view('audit-program.show', [
            'procedure' => $auditProgram,
            'canReview' => $auditProgram->canReview($user),
            'canEdit' => $auditProgram->canEdit($user),
            // Ketua Tim setelah Approved Penanggung Jawab: tombol Edit tampil terkunci
            'editLocked' => $auditProgram->isEditLockedFor($user),
            'canUploadDocuments' => $auditProgram->canUploadDocuments($user),
            // Tinjauan ala Google Docs (komponen yang sama dengan review draft SPT & KKP)
            'review' => [
                'canComment' => $auditProgram->canComment($user),
                'canEdit' => false, // perbaikan isi lewat form Edit Audit Program
                'composerRole' => $auditProgram->roleLabelFor($user),
                'documentLabel' => 'dokumen Audit Program',
                'threads' => AuditProgramReviewController::threads($auditProgram, $user),
                'urls' => [
                    'index' => route('audit-programs.comments.index', $auditProgram),
                    'store' => route('audit-programs.comments.store', $auditProgram),
                    'resolve' => route('audit-programs.comments.resolve', [$auditProgram, '__ID__']),
                    'destroy' => route('audit-programs.comments.destroy', [$auditProgram, '__ID__']),
                ],
            ],
        ]);
    }

    /** Unggah / ganti Audit Program bertanda tangan basah: hanya Ketua Tim SPT, setelah disetujui Penanggungjawab → Completed. */
    public function uploadSigned(Request $request, AuditProcedure $auditProgram): RedirectResponse
    {
        $procedure = $auditProgram->load('engagement.spt');
        abort_unless($procedure->canUploadSigned($request->user()), 403, 'Audit Program bertanda tangan diunggah oleh Ketua Tim setelah disetujui Penanggungjawab.');

        $types = strtoupper(implode(', ', AuditProcedure::SIGNED_TYPES));
        $validator = Validator::make($request->all(), [
            'signed_file' => ['required', 'file', 'max:10240', 'mimes:'.implode(',', AuditProcedure::SIGNED_TYPES)],
        ], [
            'signed_file.required' => 'Pilih file Audit Program yang sudah ditandatangani.',
            'signed_file.mimes' => "Audit Program bertanda tangan harus berformat {$types}.",
            'signed_file.max' => 'Ukuran file maksimal 10 MB.',
        ]);
        if ($validator->fails()) {
            return back()->with('error', $validator->errors()->first());
        }

        $file = $request->file('signed_file');
        $first = blank($procedure->signed_file_path);
        $disk = Storage::disk(AuditProcedure::SIGNED_DISK);
        if (! $first) {
            $disk->delete($procedure->signed_file_path);
        }
        $procedure->update([
            'signed_file_path' => $file->storeAs('audit-program-signed', Str::random(32).'.'.strtolower($file->getClientOriginalExtension()), AuditProcedure::SIGNED_DISK),
            'signed_file_name' => $file->getClientOriginalName(),
            'signed_uploaded_by' => $request->user()->id,
            'signed_uploaded_at' => now(),
        ]);

        (new AuditActivity(
            'pka',
            $first ? "Audit Program {$procedure->procedure_code} selesai (Completed)" : "Audit Program {$procedure->procedure_code} bertanda tangan diganti",
            "{$procedure->area} ({$procedure->engagement->engagement_code}) · Audit Program bertanda tangan diunggah oleh {$request->user()->name}.",
            route('audit-programs.show', $procedure),
        ))->sendTo($this->supervisors($procedure)->merge($procedure->auditors));

        return back()->with('status', "Audit Program bertanda tangan {$procedure->procedure_code} berhasil diunggah. Status: Completed.");
    }

    /** Lihat Audit Program bertanda tangan. */
    public function signed(AuditProcedure $auditProgram)
    {
        $disk = Storage::disk(AuditProcedure::SIGNED_DISK);
        abort_unless($auditProgram->signed_file_path && $disk->exists($auditProgram->signed_file_path), 404);

        return response()->file($disk->path($auditProgram->signed_file_path), [
            'Content-Disposition' => 'inline; filename="'.addslashes($auditProgram->signed_file_name ?: 'audit-program-bertanda-tangan').'"',
        ]);
    }

    /**
     * Rapikan isian tabel DA-004AP: pelaksana (checklist) menjadi daftar, teks dipangkas,
     * butir langkah kerja kosong dibuang, baris V selalu tujuh butir.
     */
    /** HTML editor dibersihkan (daftar putih RichText) + format huruf bawaan tempelan mengikuti template; null bila kosong. */
    public static function cleanRich(mixed $value, ?int $plainMax = null): ?string
    {
        $value = RichText::templateFont(RichText::clean(is_scalar($value) ? (string) $value : null));
        if ($value !== null && $plainMax !== null && ! RichText::isHtml($value)) {
            $value = mb_substr(trim($value), 0, $plainMax);
        }

        return $value;
    }

    private static function cleanRichInput(Request $request): void
    {
        foreach (AuditProcedure::RICH_FIELDS as $field) {
            if ($request->has($field)) {
                $request->merge([$field => static::cleanRich($request->input($field))]);
            }
        }
    }

    /**
     * Pratinjau dokumen DA-004AP dari isian form yang belum disimpan (kertas di samping form tambah / ubah Audit Program).
     * Tidak menyimpan apa pun; memakai partial dokumen yang sama dengan halaman Audit Program (termasuk Perubahan Format Surat).
     */
    public function preview(Request $request)
    {
        $user = $request->user();
        $procedure = $request->filled('procedure') ? AuditProcedure::findOrFail((int) $request->input('procedure')) : null;
        $engagementId = $procedure?->audit_engagement_id ?? (int) $request->input('audit_engagement_id');
        $engagement = AuditEngagement::with(['department', 'lead', 'spt.penanggungjawab', 'spt.penyelia', 'spt.ketuaTim', 'spt.anggotaTim'])->find($engagementId);
        if (! $engagement) {
            return response('<div class="ap-preview-empty"><i class="fa-regular fa-file-lines"></i> Pilih engagement untuk melihat pratinjau dokumen.</div>');
        }
        abort_unless($procedure ? $procedure->canEdit($user) : AuditProcedure::canCreateFor($engagement, $user), 403);
        static::cleanRichInput($request);

        $draft = $procedure ? clone $procedure : new AuditProcedure(['status' => 'Not Started']);
        $draft->setRelation('engagement', $engagement);
        if (! $procedure) {
            $year = $engagement->start_date?->year ?? now()->year;
            $number = AuditProcedure::nextNumber($year);
            $draft->procedure_code = sprintf('APR-%d-%03d', $year, $number);
            $draft->working_paper_code = sprintf('KKP-%d-%03d', $year, $number);
            $draft->setRelation('creator', $user);
        }
        $date = fn ($value) => is_string($value) && strtotime($value) !== false ? $value : null;
        $draft->forceFill([
            'area' => mb_substr((string) $request->input('area'), 0, 255),
            'audit_period' => mb_substr((string) $request->input('audit_period'), 0, 255),
            'execution_start' => $date($request->input('execution_start')),
            'execution_end' => $date($request->input('execution_end')),
            'objective' => $request->input('objective'),
            'scope' => $request->input('scope'),
            'risk_identification' => $request->input('risk_identification'),
            'program_rows' => static::normalizeRows((array) $request->input('program_rows', [])),
        ]);

        return response()->view('audit-program.partials.document', ['procedure' => $draft]);
    }

    public static function normalizeRows(array $input): array
    {
        $text = fn ($value, int $max) => ($value = trim((string) (is_scalar($value) ? $value : ''))) === '' ? null : mb_substr($value, 0, $max);
        $meta = fn (array $data) => [
            'pelaksana' => AuditProcedure::executorList($data['pelaksana'] ?? []),
            'waktu' => $text($data['waktu'] ?? null, 255),
            'keterangan' => $text($data['keterangan'] ?? null, 1000),
        ];

        $rows = [];
        foreach (array_keys(AuditProcedure::PROGRAM_ROWS) as $key) {
            $data = (array) ($input[$key] ?? []);
            $rows[$key] = $meta($data);
            if (in_array($key, AuditProcedure::ROWS_WITHOUT_EXECUTOR, true)) {
                $rows[$key]['pelaksana'] = []; // I & II: tanpa Pelaksana & Waktu
                $rows[$key]['waktu'] = null;
            }
            $items = array_values(array_filter((array) ($data['items'] ?? []), 'is_array'));

            if (isset(AuditProcedure::STEP_ROWS[$key])) {
                // Teks butir dari editor rich text: HTML bersih (tidak dipotong agar tag tidak rusak); teks polos maks. 3000
                $rows[$key]['items'] = collect($items)
                    ->map(fn (array $item) => ['text' => (string) static::cleanRich($item['text'] ?? null, 3000)] + $meta($item))
                    ->filter(fn (array $item) => $item['text'] !== '')
                    ->take(AuditProcedure::MAX_STEP_ITEMS)->values()->all();
            } elseif ($key === 'penyelesaian' && $items !== []) {
                $rows[$key]['items'] = collect(AuditProcedure::COMPLETION_STEPS)->keys()
                    ->map(fn (int $i) => $meta((array) ($data['items'][$i] ?? [])))->all();
            }
        }

        return $rows;
    }

    /** Dokumen Audit Program siap cetak (format DA-004AP, A4 lanskap). */
    public function print(AuditProcedure $auditProgram): View
    {
        $auditProgram->load(['engagement.department', 'engagement.spt.penanggungjawab', 'engagement.spt.penyelia', 'engagement.spt.ketuaTim', 'auditor', 'auditors', 'reviewer', 'penyeliaReviewer', 'creator']);

        return view('audit-program.print', ['procedure' => $auditProgram]);
    }

    /**
     * Alur status: Not Started → In Progress → Completed (wajib hasil) → Penyelia Reviewed (diperiksa Penyelia)
     * → Reviewed (disetujui Penanggungjawab). Penanggungjawab baru dapat menyetujui setelah Penyelia memeriksa.
     * Penyelia / Penanggungjawab dapat mengembalikan ke In Progress untuk diperbaiki (wajib catatan).
     */
    public function updateStatus(Request $request, AuditProcedure $auditProgram): RedirectResponse
    {
        $procedure = $auditProgram->load('engagement.spt', 'engagement.lead', 'auditor', 'auditors');
        $user = $request->user();

        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(AuditProcedure::STATUSES))],
            'result' => ['nullable', 'string', 'max:20000'],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $to = $validated['status'];
        $from = $procedure->status;

        $allowed = [
            'Not Started' => ['In Progress'],
            'In Progress' => ['Completed'],
            'Completed' => ['Penyelia Reviewed', 'In Progress'],
            'Penyelia Reviewed' => ['Reviewed', 'In Progress'],
            'Reviewed' => ['In Progress'],
        ];
        // Persetujuan Penanggungjawab hanya setelah Audit Program diperiksa Penyelia
        if ($to === 'Reviewed' && $from === 'Completed') {
            throw ValidationException::withMessages(['status' => 'Audit Program harus diperiksa (direview) Penyelia terlebih dahulu sebelum disetujui Penanggungjawab.']);
        }
        if (! in_array($to, $allowed[$from] ?? [], true)) {
            throw ValidationException::withMessages(['status' => "Status tidak dapat diubah dari {$from} ke {$to}."]);
        }

        $returning = $to === 'In Progress' && $from !== 'Not Started';
        match (true) {
            $to === 'Penyelia Reviewed' => abort_unless($procedure->canPenyeliaReview($user), 403, 'Pemeriksaan (tinjauan) Audit Program pada tahap ini merupakan kewenangan Penyelia.'),
            $to === 'Reviewed' => abort_unless($procedure->canFinalReview($user), 403, 'Persetujuan akhir Audit Program merupakan kewenangan Penanggungjawab.'),
            $returning => abort_unless($procedure->canReturn($user), 403, 'Hanya Penyelia atau Penanggungjawab yang dapat mengembalikan Audit Program untuk perbaikan.'),
            // Mulai pengerjaan: hanya Ketua Tim SPT engagement-nya (atau Administrator)
            $from === 'Not Started' => abort_unless($procedure->canStart($user), 403, 'Pengerjaan Audit Program hanya dapat dimulai oleh Ketua Tim pada SPT engagement-nya.'),
            // Selesaikan & ajukan (submit ke Penyelia): hanya Ketua Tim SPT (atau Administrator)
            default => abort_unless($procedure->canProgress($user), 403, 'Audit Program diajukan untuk ditinjau oleh Ketua Tim SPT. Penyelia memeriksa setelah diajukan, lalu Penanggungjawab menyetujui.'),
        };
        if ($returning && trim((string) ($validated['review_note'] ?? '')) === '') {
            throw ValidationException::withMessages(['review_note' => 'Jelaskan perbaikan yang diperlukan pada catatan tinjauan.']);
        }

        $changes = ['status' => $to];
        if ($to === 'In Progress') {
            $changes['started_at'] = $procedure->started_at ?? now();
            $changes += ['reviewed_by' => null, 'reviewed_at' => null, 'penyelia_reviewed_by' => null, 'penyelia_reviewed_at' => null];
            if ($procedure->signed_file_path) {
                // Dibuka kembali: Audit Program bertanda tangan yang lama tidak berlaku lagi
                Storage::disk(AuditProcedure::SIGNED_DISK)->delete($procedure->signed_file_path);
                $changes += ['signed_file_path' => null, 'signed_file_name' => null, 'signed_uploaded_by' => null, 'signed_uploaded_at' => null];
            }
            if ($returning) {
                $changes['review_note'] = $validated['review_note'] ?? $procedure->review_note;
            }
        }
        if ($to === 'Completed') {
            $result = trim((string) ($validated['result'] ?? $procedure->result));
            if ($result === '') {
                throw ValidationException::withMessages(['result' => 'Hasil pengujian / kesimpulan wajib diisi sebelum prosedur diselesaikan.']);
            }
            $changes += ['result' => $result, 'completed_at' => now()];
        }
        if ($to === 'Penyelia Reviewed') {
            $changes += ['penyelia_reviewed_by' => $user->id, 'penyelia_reviewed_at' => now(), 'review_note' => $validated['review_note'] ?? null];
        }
        if ($to === 'Reviewed') {
            $changes += ['reviewed_by' => $user->id, 'reviewed_at' => now(), 'review_note' => $validated['review_note'] ?? $procedure->review_note];
        }

        $procedure->update($changes);

        // Setiap perubahan tahap diberitahukan kepada Penanggungjawab, Penyelia, dan Ketua Tim SPT;
        // hasil tinjauan juga kepada auditor pelaksana. Pelaku aksi sendiri tidak dikirimi (AuditActivity::sendTo).
        $engagement = $procedure->engagement;
        $supervisors = $this->supervisors($procedure);
        [$title, $recipients, $important] = match (true) {
            $to === 'Completed' => ["Prosedur {$procedure->procedure_code} selesai — menunggu ditinjau Penyelia", $supervisors, true],
            $to === 'Penyelia Reviewed' => ["Prosedur {$procedure->procedure_code} Approved Penyelia — menunggu persetujuan Penanggung Jawab", $supervisors, true],
            $to === 'Reviewed' => ["Prosedur {$procedure->procedure_code} Approved Penanggung Jawab", $supervisors->merge($procedure->auditors), false],
            $from === 'Not Started' => ["Prosedur {$procedure->procedure_code} mulai dikerjakan", $supervisors, false],
            default => ["Prosedur {$procedure->procedure_code} dikembalikan untuk perbaikan", $supervisors->merge($procedure->auditors), false],
        };
        (new AuditActivity(
            'pka',
            $title,
            "{$procedure->area} ({$engagement->engagement_code}) · {$procedure->working_paper_code} · oleh {$user->name}.",
            route('audit-programs.show', $procedure),
            important: $important,
        ))->sendTo($recipients);

        return back()->with('status', "Status {$procedure->procedure_code}: {$from} → {$to}.");
    }
}
