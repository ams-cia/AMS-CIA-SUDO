<?php

namespace App\Http\Controllers;

use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperAttachment;
use App\Models\WorkingPaperSection;
use App\Notifications\AuditActivity;
use App\Services\Summary\KkpSectionSummarizer;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kertas Kerja Pemeriksaan (KKP) format DA-005KKP.
 * Satu KKP (satu Nomor KKP) memuat satu atau lebih bagian "Judul KKP" beserta Hasil Analisisnya
 * (KKP 1, KKP 2, ...), masing-masing dicetak pada halaman tersendiri.
 */
class WorkingPaperController extends Controller
{
    /** Jumlah maksimal bagian (Judul KKP) dalam satu KKP. */
    private const MAX_SECTIONS = 30;

    /** Isian form yang bukan kolom working_papers. */
    private const NON_COLUMNS = ['sections', 'attachments', 'attachment_tokens', 'remove_attachments'];

    public function index(Request $request): View
    {
        $papers = WorkingPaper::with(['engagement', 'preparer', 'reviewer', 'ketuaTim', 'sections.preparer', 'attachments'])->orderBy('wp_code')->get();

        $counts = array_fill_keys(array_keys(WorkingPaper::STATUSES), 0);
        foreach ($papers as $paper) {
            $counts[$paper->status]++;
        }

        return view('working-papers.index', [
            'counts' => $counts,
            'total' => $papers->count(),
            'engagements' => AuditEngagement::orderBy('engagement_code')->get(['id', 'engagement_code']),
            'selectedEngagement' => (string) $request->query('engagement', ''),
            'canCreate' => $this->creatableEngagements($request->user())->isNotEmpty(),
            // Anggota Tim yang Audit Program-nya belum disetujui: tombol belum tampil, diberi keterangan
            'createBlocked' => $this->waitingEngagements($request->user())->isNotEmpty(),
            'rows' => $papers->map(fn (WorkingPaper $p) => [
                'id' => $p->id,
                'code' => $p->wp_code,
                'title' => $p->title,
                'more_titles' => max(0, $p->sections->count() - 1),
                'engagement_id' => (string) $p->audit_engagement_id,
                'engagement' => $p->engagement?->engagement_code,
                'area' => $p->area,
                // Penyusun = seluruh "Disiapkan oleh" pada bagian KKP
                'preparer' => $p->sections->pluck('preparer.name')->filter()->unique()->implode(', ') ?: ($p->preparer?->name ?? '-'),
                'creator_role' => $p->creator_role ? "Dibuat {$p->creator_role}" : null,
                'reviewer' => ($p->reviewer ?? $p->ketuaTim)?->name,
                'date' => $p->prepared_date->toDateString(),
                'file' => $p->file_extension,
                'more_files' => max(0, $p->attachments->count() - 1),
                'status' => $p->status,
                'url' => route('working-papers.show', $p),
                'edit_url' => route('working-papers.edit', $p),
                'delete_url' => route('working-papers.destroy', $p),
            ])->values(),
        ]);
    }

    /** KKP dibuat oleh Anggota Tim SPT engagement, setelah Audit Program engagement itu disetujui. */
    public function create(Request $request): View
    {
        $engagements = $this->creatableEngagements($request->user());
        abort_if($engagements->isEmpty(), 403, $this->waitingEngagements($request->user())->isNotEmpty() ? 'KKP dapat dibuat setelah Audit Program engagement disetujui (seluruh prosedur berstatus Reviewed).' : 'KKP hanya dapat dibuat oleh Anggota Tim pada SPT engagement.');

        return view('working-papers.form', $this->formData(new WorkingPaper([
            'audit_engagement_id' => $request->query('engagement'),
            'prepared_date' => now(),
            'prepared_by' => $request->user()->id,
        ]), $engagements));
    }

    /**
     * Pembuat dicatat dari user yang login. Bila ia Ketua Tim engagement, dirinya otomatis
     * menjadi Ketua Tim & reviewer; bila Penyelia / Anggota Tim, Ketua Tim diambil dari tim pemeriksaan.
     * "Disiapkan oleh" tiap bagian dipilih dari tim pemeriksaan.
     */
    public function store(Request $request, KkpSectionSummarizer $summarizer): RedirectResponse
    {
        $user = $request->user();
        $this->lockSections($request);
        $validated = $this->validatePaper($request);
        $engagement = AuditEngagement::with('spt.anggotaTim', 'spt.penyelia', 'spt.ketuaTim', 'lead')->findOrFail($validated['audit_engagement_id']);

        // Hanya Anggota Tim SPT, setelah Audit Program disetujui
        abort_unless($engagement->hasAnggotaTim($user), 403, 'KKP hanya dapat dibuat oleh Anggota Tim pada SPT engagement.');
        if (! $engagement->auditProgramApproved()) {
            throw ValidationException::withMessages(['audit_engagement_id' => 'KKP dapat dibuat setelah Audit Program engagement disetujui (seluruh prosedur berstatus Reviewed).']);
        }
        $role = 'Anggota Tim';
        $leaderId = WorkingPaper::teamLeaderId($engagement);
        if (! $leaderId) {
            throw ValidationException::withMessages(['audit_engagement_id' => 'Engagement ini belum memiliki Ketua Tim (SPT / Lead Auditor), sehingga reviewer KKP tidak dapat ditentukan.']);
        }
        $this->ensureTeamPreparers($engagement, $validated['sections']);
        $procedure = isset($validated['audit_procedure_id']) ? AuditProcedure::find($validated['audit_procedure_id']) : null;
        // Sasaran, Tujuan, Ruang Lingkup, Identifikasi Resiko, dan Teknik disalin dari Audit Program
        $validated = WorkingPaper::programFields($procedure ? [$procedure] : $engagement->procedures) + $validated;

        $paper = DB::transaction(function () use ($request, $validated, $engagement, $procedure, $user, $role, $leaderId) {
            $paper = new WorkingPaper(collect($validated)->except(self::NON_COLUMNS)->all() + ['title' => $validated['sections'][0]['title']]);
            $paper->wp_code = $procedure?->working_paper_code ?? WorkingPaper::nextCode($engagement->start_date->year);
            $paper->status = 'In Progress';
            $paper->prepared_by = $paper->created_by = $user->id;
            $paper->creator_role = $role;
            $paper->ketua_tim_id = $paper->reviewed_by = $leaderId;
            $paper->save();
            // Lampiran disimpan dahulu agar mention file baru pada isian menunjuk ke lampirannya
            $validated = $this->syncAttachments($request, $paper, $validated);
            $paper->fill(collect($validated)->only(WorkingPaper::RICH_FIELDS)->all())->save();
            $this->saveSections($paper, $validated['sections']);

            return $paper;
        });

        // Ringkasan otomatis tiap bagian (uraian + lampiran) dibuat setelah KKP tersimpan
        $summarizer->refreshStale($paper, $user);

        if ((int) $leaderId !== (int) $user->id) {
            (new AuditActivity(
                'wp',
                'KKP baru di tim Anda',
                "{$paper->wp_code} — {$paper->title} ({$engagement->engagement_code}) dibuat oleh {$user->name}; Anda Ketua Tim / reviewer.",
                route('working-papers.show', $paper),
            ))->sendTo($paper->ketuaTim);
        }

        return redirect()->route('working-papers.show', $paper)
            ->with('status', "Kertas kerja {$paper->wp_code} berhasil dibuat.");
    }

    public function show(WorkingPaper $workingPaper): View
    {
        $workingPaper->load(['engagement.department', 'engagement.spt', 'engagement.lead', 'procedure', 'risk', 'preparer', 'reviewer', 'ketuaTim', 'finding', 'sections.preparer', 'attachments.uploader']);
        $user = request()->user();

        return view('working-papers.show', [
            'paper' => $workingPaper,
            'canEdit' => $workingPaper->canEdit($user),
            'canReview' => $workingPaper->canReview($user),
            // Reviu ala Google Docs (komponen yang sama dengan review draft SPT)
            'review' => [
                'canComment' => $workingPaper->canComment($user),
                'canEdit' => false, // perbaikan isi lewat form "Isi / Edit KKP"
                'composerRole' => $workingPaper->roleLabelFor($user),
                'documentLabel' => 'dokumen KKP',
                'threads' => WorkingPaperReviewController::threads($workingPaper, $user),
                'urls' => [
                    'index' => route('working-papers.comments.index', $workingPaper),
                    'store' => route('working-papers.comments.store', $workingPaper),
                    'resolve' => route('working-papers.comments.resolve', [$workingPaper, '__ID__']),
                    'destroy' => route('working-papers.comments.destroy', [$workingPaper, '__ID__']),
                ],
            ],
        ]);
    }

    /**
     * Isi / tambah bagian KKP: seluruh tim pemeriksaan (sebelum Reviewed), atau Administrator kapan saja.
     * Bagian yang sudah disimpan hanya dapat diubah penyusunnya (lockSections).
     */
    public function edit(Request $request, WorkingPaper $workingPaper): View
    {
        abort_unless($workingPaper->canEdit($request->user()), 403);

        return view('working-papers.form', $this->formData($workingPaper));
    }

    public function update(Request $request, WorkingPaper $workingPaper, KkpSectionSummarizer $summarizer): RedirectResponse
    {
        abort_unless($workingPaper->canEdit($request->user()), 403);

        $locked = $this->lockSections($request, $workingPaper);
        $validated = $this->validatePaper($request, $workingPaper);
        $this->ensureTeamPreparers($workingPaper->engagement, $validated['sections'], $locked);
        // Isian dari Audit Program diperbarui mengikuti isi Audit Program terkini; yang belum ada di
        // Audit Program tidak mengosongkan isi KKP yang sudah tersimpan (KKP lama yang diisi manual)
        $validated = array_filter(WorkingPaper::programFields($workingPaper->sourceProcedures()), fn ($value) => $value !== null) + $validated;

        DB::transaction(function () use ($request, &$validated, $workingPaper) {
            $validated = $this->syncAttachments($request, $workingPaper, $validated);
            $workingPaper->fill(collect($validated)->except([...self::NON_COLUMNS, 'audit_engagement_id', 'audit_procedure_id'])->all());
            $workingPaper->save();
            $this->saveSections($workingPaper, $validated['sections']);
            // Highlight komentar reviu mengikuti teks yang diperbaiki
            $workingPaper->reanchorComments();
        });
        // Ringkasan otomatis dibuat ulang hanya untuk bagian yang isi / lampirannya berubah
        $summarizer->refreshStale($workingPaper, $request->user());

        return redirect()->route('working-papers.show', $workingPaper)
            ->with('status', "Kertas kerja {$workingPaper->wp_code} diperbarui.");
    }

    /** Hapus kertas kerja (Administrator). Ditolak bila sudah dijadikan temuan. */
    public function destroy(WorkingPaper $workingPaper): RedirectResponse
    {
        if ($workingPaper->finding_id) {
            return back()->with('error', "Kertas kerja {$workingPaper->wp_code} sudah dijadikan temuan sehingga tidak dapat dihapus.");
        }

        $workingPaper->delete();

        return redirect()->route('working-papers.index')->with('status', "Kertas kerja {$workingPaper->wp_code} dihapus.");
    }

    /**
     * Alur reviu: In Progress → In Review (ajukan) → Reviewed (setujui),
     * atau kembali ke In Progress (dikembalikan / dibuka ulang, wajib catatan).
     */
    public function updateStatus(Request $request, WorkingPaper $workingPaper): RedirectResponse
    {
        $paper = $workingPaper->load('engagement.spt', 'engagement.lead', 'preparer', 'ketuaTim', 'sections.preparer');
        $user = $request->user();

        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(WorkingPaper::STATUSES))],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $from = $paper->status;
        $to = $validated['status'];

        $allowed = ['In Progress' => ['In Review'], 'In Review' => ['Reviewed', 'In Progress'], 'Reviewed' => ['In Progress']];
        if (! in_array($to, $allowed[$from] ?? [], true)) {
            throw ValidationException::withMessages(['status' => "Status tidak dapat diubah dari {$from} ke {$to}."]);
        }

        // Penerima kabar hasil reviu: pembuat KKP dan seluruh penyusun bagian
        $writers = collect([$paper->preparer])->merge($paper->sections->pluck('preparer'))
            ->filter()->unique('id')->reject(fn (User $writer) => (int) $writer->id === (int) $user->id)->all();

        if ($to === 'In Review') {
            abort_unless($paper->canEdit($user), 403);
            // Setiap Judul KKP wajib memiliki hasil analisis (KKP lama tanpa bagian memakai kolom KKP).
            $sections = $paper->sections->isNotEmpty() ? $paper->sections : collect([$paper]);
            $incomplete = $sections->first(fn ($s) => blank($s->kondisi));
            if ($incomplete) {
                $position = $incomplete instanceof WorkingPaperSection ? $incomplete->position : 1;
                throw ValidationException::withMessages(['status' => "Lengkapi HASIL ANALISIS KKP {$position} (minimal Uraian KONDISI) sebelum diajukan untuk reviu."]);
            }
            $paper->update(['status' => 'In Review', 'submitted_at' => now()]);
            if ((int) $paper->ketua_tim_id !== (int) $user->id) {
                $this->notify($paper, "KKP {$paper->wp_code} menunggu reviu Anda", [$paper->ketuaTim]);
            }
        } else {
            abort_unless($paper->canReview($user), 403, 'Hanya Ketua Tim KKP ini yang dapat mereviu dan memfinalisasi kertas kerja.');

            if ($to === 'Reviewed') {
                $paper->update(['status' => 'Reviewed', 'reviewed_by' => $user->id, 'reviewed_at' => now(), 'review_note' => $validated['review_note'] ?? null]);
                $this->notify($paper, "KKP {$paper->wp_code} telah direviu", $writers);
            } else {
                // Perbaikan dijelaskan lewat catatan reviu atau komentar terbuka pada dokumen
                $openComments = $paper->comments()->whereNull('resolved_at')->count();
                if (blank($validated['review_note'] ?? null) && ($to === 'In Progress' && $from === 'Reviewed' || $openComments === 0)) {
                    throw ValidationException::withMessages(['review_note' => $from === 'Reviewed'
                        ? 'Jelaskan alasan KKP dibuka kembali.'
                        : 'Jelaskan perbaikan yang diperlukan pada catatan reviu, atau beri komentar pada dokumen KKP.']);
                }
                // Reviewer tetap Ketua Tim (audit trail); hanya waktu reviu yang dikosongkan
                $paper->update(['status' => 'In Progress', 'reviewed_at' => null, 'review_note' => $validated['review_note'] ?? null]);
                $this->notify($paper, "KKP {$paper->wp_code} dikembalikan untuk perbaikan", $writers);
            }
        }

        return back()->with('status', "Status {$paper->wp_code}: {$from} → {$to}.");
    }

    /** Dokumen KKP siap cetak / simpan PDF (format DA-005KKP). */
    public function print(WorkingPaper $workingPaper): View
    {
        return view('working-papers.print', ['paper' => $workingPaper->load(['engagement.department', 'engagement.spt', 'preparer', 'reviewer', 'ketuaTim', 'sections.preparer', 'attachments'])]);
    }

    /**
     * Tombol "Buat Ringkasan" / "Buat Ulang" pada form: rangkum uraian bagian yang tersimpan beserta
     * seluruh lampiran KKP. Dapat dipakai seluruh tim pemeriksaan (ringkasan tidak mengubah isi bagian).
     */
    public function summarize(Request $request, WorkingPaper $workingPaper, WorkingPaperSection $section, KkpSectionSummarizer $summarizer): JsonResponse
    {
        abort_unless((int) $section->working_paper_id === (int) $workingPaper->id, 404);
        abort_unless($workingPaper->canEdit($request->user()), 403);

        $workingPaper->load('attachments');
        $summary = $summarizer->refresh($section, $workingPaper, $request->user());

        return response()->json($section->summaryData() + [
            'message' => $summary ? 'Ringkasan dibuat dari isi dan lampiran yang tersimpan.' : 'Bagian ini belum memiliki isi maupun lampiran untuk dirangkum.',
        ]);
    }

    /**
     * Lampiran KKP: dibuka langsung di browser untuk pratinjau (gambar, PDF, teks), atau diunduh
     * (?download=1 dan jenis file lain — Excel / Word dipratinjau oleh popup dari isi file ini).
     */
    public function attachment(Request $request, WorkingPaper $workingPaper, WorkingPaperAttachment $attachment): StreamedResponse
    {
        $disk = Storage::disk(WorkingPaper::FILE_DISK);
        abort_unless((int) $attachment->working_paper_id === (int) $workingPaper->id && $disk->exists($attachment->file_path), 404);

        if ($request->boolean('download') || ! $attachment->inline_type) {
            return $disk->download($attachment->file_path, $attachment->file_name);
        }

        return $disk->response($attachment->file_path, $attachment->file_name, [
            'Content-Type' => $attachment->inline_type,
            'Content-Disposition' => 'inline; filename="'.addslashes($attachment->file_name).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function validatePaper(Request $request, ?WorkingPaper $paper = null): array
    {
        // Isian rich text (HTML dari editor)
        $text = ['nullable', 'string', 'max:200000'];
        $fileTypes = implode(',', WorkingPaper::FILE_TYPES);

        $validated = $request->validate([
            'audit_engagement_id' => [$paper ? 'nullable' : 'required', 'exists:audit_engagements,id'],
            'audit_procedure_id' => ['nullable', 'exists:audit_procedures,id', Rule::unique('working_papers', 'audit_procedure_id')->ignore($paper?->id)],
            // Identitas pemeriksaan (halaman 1 DA-005KKP); Sasaran, Tujuan, Ruang Lingkup, Identifikasi Resiko,
            // dan Teknik tidak diisi di form — diambil dari Audit Program (WorkingPaper::programFields)
            'periode_pemeriksaan' => ['nullable', 'string', 'max:255'],
            // Nomor KKP & Tanggal
            'area' => ['required', 'string', 'max:255'],
            'prepared_date' => ['required', 'date'],
            // Lampiran: beberapa file sekaligus; token = penanda file baru yang di-mention pada isian
            'attachments' => ['nullable', 'array', 'max:'.WorkingPaper::FILES_PER_UPLOAD],
            'attachments.*' => ['file', 'max:'.WorkingPaper::FILE_MAX_KB, 'mimes:'.$fileTypes, 'extensions:'.$fileTypes],
            'attachment_tokens' => ['nullable', 'array'],
            'attachment_tokens.*' => ['nullable', 'string', 'regex:/^new-\d+$/'],
            'remove_attachments' => ['nullable', 'array'],
            'remove_attachments.*' => ['integer'],
            // Bagian KKP: Judul KKP, Disiapkan oleh, Hasil Analisis
            'sections' => ['required', 'array', 'min:1', 'max:'.self::MAX_SECTIONS],
            'sections.*.id' => ['nullable', 'integer'],
            'sections.*.title' => ['required', 'string', 'max:255'],
            'sections.*.prepared_by' => ['required', 'exists:users,id'],
            ...collect(WorkingPaper::ANALYSIS_SECTIONS)->keys()->mapWithKeys(fn ($field) => ["sections.*.{$field}" => $text])->all(),
        ], [
            'audit_engagement_id.required' => 'Engagement wajib dipilih.',
            'audit_procedure_id.unique' => 'Prosedur ini sudah memiliki kertas kerja.',
            'area.required' => 'Area wajib diisi.',
            'prepared_date.required' => 'Tanggal KKP wajib diisi.',
            'attachments.max' => 'Maksimal :max lampiran dalam sekali simpan.',
            'attachments.*.mimes' => 'Lampiran harus berformat '.strtoupper(implode(', ', WorkingPaper::FILE_TYPES)).'.',
            'attachments.*.extensions' => 'Lampiran harus berformat '.strtoupper(implode(', ', WorkingPaper::FILE_TYPES)).'.',
            'attachments.*.max' => 'Ukuran lampiran maksimal '.(WorkingPaper::FILE_MAX_KB / 1024).' MB per file.',
            'sections.required' => 'Isi minimal satu Judul KKP.',
            'sections.max' => 'Maksimal :max Judul KKP dalam satu KKP.',
            'sections.*.title.required' => 'Judul KKP :position wajib diisi.',
            'sections.*.prepared_by.required' => '"Disiapkan oleh" pada KKP :position wajib dipilih.',
        ]);
        $validated['sections'] = array_values($validated['sections']);
        // Isian editor dibersihkan (daftar putih tag & gaya) sebelum disimpan
        foreach (WorkingPaper::RICH_FIELDS as $field) {
            if (isset($validated[$field])) {
                $validated[$field] = RichText::clean($validated[$field]);
            }
        }
        foreach ($validated['sections'] as &$section) {
            foreach (array_keys(WorkingPaper::ANALYSIS_SECTIONS) as $field) {
                if (isset($section[$field])) {
                    $section[$field] = RichText::clean($section[$field]);
                }
            }
        }
        unset($section);
        // Baris baru disamakan (\n) agar posisi highlight komentar reviu cocok dengan teks di dokumen
        array_walk_recursive($validated, function (&$value) {
            if (is_string($value)) {
                $value = str_replace("\r\n", "\n", $value);
            }
        });

        // Prosedur harus milik engagement yang dipilih
        if (! empty($validated['audit_procedure_id']) && ! $paper) {
            $procedure = AuditProcedure::find($validated['audit_procedure_id']);
            if ((int) $procedure->audit_engagement_id !== (int) $validated['audit_engagement_id']) {
                throw ValidationException::withMessages(['audit_procedure_id' => 'Prosedur tidak termasuk dalam engagement yang dipilih.']);
            }
        }

        return $validated;
    }

    /**
     * Tiap bagian KKP (KKP 1, KKP 2, ...) hanya dapat diubah / dihapus oleh user yang mengisi dan
     * menyimpannya; anggota tim lain menambah bagiannya sendiri. Sebelum validasi, bagian milik orang lain
     * dikembalikan ke isi tersimpan (apa pun yang dikirim form, termasuk bila dibuang dari form), dan
     * "Disiapkan oleh" bagian lainnya diisi user yang login. Administrator tidak dibatasi.
     *
     * @return array<int, int> id bagian yang terkunci bagi user
     */
    private function lockSections(Request $request, ?WorkingPaper $paper = null): array
    {
        $user = $request->user();
        $posted = $request->input('sections');
        if ($user->isAdministrator() || ! is_array($posted)) {
            return [];
        }

        $fields = ['id', 'title', 'prepared_by', ...array_keys(WorkingPaper::ANALYSIS_SECTIONS)];
        $existing = ($paper?->sections ?? collect())->keyBy('id');
        $locked = $existing->reject(fn (WorkingPaperSection $section) => $section->canEdit($user));

        // Urutan: bagian yang sudah ada tetap pada posisinya, bagian baru di belakang
        $rows = $locked->map(fn (WorkingPaperSection $section) => [$section->position, $section->only($fields)])->values();
        foreach ($posted as $data) {
            $id = (int) (is_array($data) ? ($data['id'] ?? 0) : 0);
            if (! is_array($data) || $locked->has($id)) {
                continue;
            }
            $rows->push([$existing->get($id)?->position ?? PHP_INT_MAX, ['prepared_by' => $user->id] + $data]);
        }

        $request->merge(['sections' => $rows->sortBy(fn (array $row) => $row[0])->pluck(1)->values()->all()]);

        return $locked->keys()->all();
    }

    /**
     * "Disiapkan oleh" harus anggota tim pemeriksaan (Penyelia, Ketua Tim, Anggota Tim).
     *
     * @param  array<int, int>  $skip  id bagian yang tidak diubah (terkunci bagi user)
     */
    private function ensureTeamPreparers(AuditEngagement $engagement, array $sections, array $skip = []): void
    {
        $engagement->loadMissing(['lead', 'spt.penyelia', 'spt.ketuaTim', 'spt.anggotaTim']);
        foreach ($sections as $index => $section) {
            if (in_array((int) ($section['id'] ?? 0), $skip, true)) {
                continue;
            }
            if (! $engagement->isTeamMember((int) $section['prepared_by'])) {
                throw ValidationException::withMessages(["sections.{$index}.prepared_by" => '"Disiapkan oleh" pada KKP '.($index + 1).' harus berasal dari tim SPT engagement (Penyelia, Ketua Tim, atau Anggota Tim).']);
            }
        }
    }

    /** Simpan bagian sesuai urutan form: ubah yang ada, tambah yang baru, hapus yang dibuang. */
    private function saveSections(WorkingPaper $paper, array $sections): void
    {
        $existing = $paper->sections()->get()->keyBy('id');
        $kept = [];

        foreach ($sections as $index => $data) {
            $attributes = collect($data)->except('id')->all() + ['position' => $index + 1];
            $section = $existing->get((int) ($data['id'] ?? 0)) ?? new WorkingPaperSection(['working_paper_id' => $paper->id]);
            $section->fill($attributes)->save();
            $kept[] = $section->id;
        }

        $paper->sections()->whereNotIn('id', $kept)->delete();
        $paper->unsetRelation('sections');
        $paper->syncFirstSection();
    }

    /**
     * Hapus lampiran yang ditandai, simpan file baru, lalu samakan mention lampiran pada seluruh isian:
     * token file baru diganti id lampirannya, nama mengikuti nama file, dan mention ke lampiran yang
     * tidak ada dijadikan teks biasa.
     */
    private function syncAttachments(Request $request, WorkingPaper $paper, array $validated): array
    {
        if ($remove = $validated['remove_attachments'] ?? []) {
            $paper->attachments()->whereKey($remove)->get()->each->delete();
        }

        $tokens = array_values($validated['attachment_tokens'] ?? []);
        $added = [];
        foreach (array_values($request->file('attachments', [])) as $index => $file) {
            $attachment = $paper->attachments()->create([
                'file_path' => $file->storeAs(
                    'working-papers',
                    Str::lower($paper->wp_code).'-'.Str::random(8).'.'.Str::lower($file->getClientOriginalExtension()),
                    WorkingPaper::FILE_DISK
                ),
                'file_name' => $file->getClientOriginalName(),
                'file_size' => $file->getSize(),
                'uploaded_by' => $request->user()->id,
            ]);
            if (isset($tokens[$index])) {
                $added[$tokens[$index]] = $attachment;
            }
        }

        $paper->unsetRelation('attachments');
        $saved = $paper->attachments->keyBy('id');
        $resolve = function (string $ref) use ($added, $saved) {
            $attachment = $added[$ref] ?? (ctype_digit($ref) ? $saved->get((int) $ref) : null);

            return $attachment ? ['id' => $attachment->id, 'name' => $attachment->file_name] : null;
        };

        foreach (WorkingPaper::RICH_FIELDS as $field) {
            if (isset($validated[$field])) {
                $validated[$field] = RichText::syncMentions($validated[$field], $resolve);
            }
        }
        foreach ($validated['sections'] as &$section) {
            foreach (array_keys(WorkingPaper::ANALYSIS_SECTIONS) as $field) {
                if (isset($section[$field])) {
                    $section[$field] = RichText::syncMentions($section[$field], $resolve);
                }
            }
        }
        unset($section);

        return $validated;
    }

    /**
     * @param  Collection<int, AuditEngagement>|null  $engagements  pilihan engagement saat membuat KKP
     */
    private function formData(WorkingPaper $paper, ?Collection $engagements = null): array
    {
        $engagements ??= static::engagementsQuery()->get();
        $user = request()->user();

        return [
            'paper' => $paper->loadMissing('preparer', 'ketuaTim', 'reviewer', 'sections', 'attachments'),
            'engagements' => $engagements,
            // Sinkronisasi SPT + isian yang diambil dari Audit Program (tampil hanya-baca di form)
            'sync' => $engagements->mapWithKeys(function (AuditEngagement $e) use ($paper) {
                $own = $paper->exists && (int) $paper->audit_engagement_id === (int) $e->id;
                $values = WorkingPaper::programFields($own ? $paper->sourceProcedures() : $e->procedures);
                if ($own) {
                    // Belum ada di Audit Program: tampilkan isi KKP yang sudah tersimpan
                    $values = collect($values)->map(fn ($value, $field) => $value ?? (RichText::plain($paper->{$field}) ?: null))->all();
                }

                return [$e->id => static::syncInfo($e) + [
                    'program' => collect(WorkingPaper::PROGRAM_FIELDS)->map(fn ($label, $field) => ['label' => $label, 'text' => $values[$field]])->values()->all(),
                ]];
            }),
            // Ketua Tim (reviewer) & peran pembuat, ditentukan otomatis per engagement
            'leaders' => $engagements->mapWithKeys(function (AuditEngagement $e) use ($user) {
                $role = WorkingPaper::teamRoleOf($e, $user);
                $leaderId = $role === 'Ketua Tim' ? $user->id : WorkingPaper::teamLeaderId($e);
                $leader = $leaderId ? collect([$e->spt?->ketuaTim, $e->lead, $user])->filter()->firstWhere('id', $leaderId) : null;

                return [$e->id => ['role' => $role, 'leader' => $leader?->formatted_name, 'self' => $leaderId !== null && (int) $leaderId === (int) $user->id]];
            }),
            'previewCode' => $paper->wp_code,
            // Komentar reviu Ketua Tim yang belum selesai, ditampilkan sebagai daftar revisi saat mengisi KKP
            'openComments' => $paper->exists
                ? collect(WorkingPaperReviewController::threads($paper, $user))->where('resolved', false)->values()
                : collect(),
        ];
    }

    private static function engagementsQuery(): Builder
    {
        return AuditEngagement::with([
            'department', 'lead', 'procedures',
            'spt.penanggungjawab', 'spt.penyelia', 'spt.ketuaTim', 'spt.anggotaTim',
        ])->orderByDesc('start_date');
    }

    /** Engagement tempat user boleh membuat KKP: ia Anggota Tim pada SPT-nya dan Audit Program-nya sudah disetujui. */
    private function creatableEngagements(User $user): Collection
    {
        return static::engagementsQuery()->get()
            ->filter(fn (AuditEngagement $e) => WorkingPaper::canCreateFor($e, $user))
            ->values();
    }

    /** Engagement tempat user Anggota Tim tetapi Audit Program-nya belum disetujui. */
    private function waitingEngagements(User $user): Collection
    {
        return static::engagementsQuery()->get()
            ->filter(fn (AuditEngagement $e) => $e->hasAnggotaTim($user) && ! $e->auditProgramApproved())
            ->values();
    }

    /**
     * Informasi yang disinkronkan ke form KKP saat engagement dipilih:
     * dari SPT (No. SPT, Menimbang, Periode Audit, seluruh petugas audit)
     * dan dari Audit Program (Nomor Audit Program, Ruang Lingkup Pemeriksaan).
     *
     * @return array{spt: array<string, mixed>|null, programs: array<int, array<string, string|null>>}
     */
    public static function syncInfo(AuditEngagement $engagement): array
    {
        $spt = $engagement->spt;
        $date = fn ($value) => $value?->locale('id')->translatedFormat('d M Y');

        return [
            'spt' => $spt ? [
                'number' => $spt->nomor_surat,
                'menimbang' => $spt->menimbang,
                'assigned_by' => $spt->ditugaskan_oleh,
                'period' => $spt->tanggal_mulai
                    ? $date($spt->tanggal_mulai).' s.d. '.($date($spt->tanggal_selesai) ?? '-')
                    : null,
                'team' => collect([
                    'Penanggungjawab' => [$spt->penanggungjawab],
                    'Penyelia' => [$spt->penyelia],
                    'Ketua Tim' => [$spt->ketuaTim],
                    'Anggota Tim' => $spt->anggotaTim->all(),
                ])->map(fn (array $users, string $role) => [
                    'role' => $role,
                    'names' => collect($users)->filter()->map(fn (User $user) => $user->name)->values()->all(),
                ])->filter(fn (array $group) => $group['names'] !== [])->values()->all(),
            ] : null,
            'programs' => $engagement->procedures->sortBy('procedure_code')->map(fn ($procedure) => [
                'code' => $procedure->procedure_code,
                'area' => $procedure->area,
                'scope' => $procedure->scope,
            ])->values()->all(),
        ];
    }

    private function notify(WorkingPaper $paper, string $title, array $recipients): void
    {
        (new AuditActivity('wp', $title, "{$paper->title} — {$paper->engagement->engagement_code}.", route('working-papers.show', $paper)))
            ->sendTo(...$recipients);
    }
}
