<?php

namespace App\Http\Controllers;

use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\Finding;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperAttachment;
use App\Models\WorkingPaperComment;
use App\Models\WorkingPaperSection;
use App\Notifications\AuditActivity;
use App\Support\KkpDtsSync;
use App\Support\Portal;
use App\Support\RichText;
use Carbon\CarbonInterface;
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
        $user = $request->user();
        $papers = WorkingPaper::with(['engagement.procedures', 'engagement.spt.anggotaTim', 'engagement.spt.auditPlan', 'preparer', 'reviewer', 'ketuaTim', 'sections.preparer', 'attachments'])->visibleTo($user)->orderBy('wp_code')->get();
        // KKP dari SPT tempat user terlibat (peran SPT, penyusun Judul KKP, atau Ketua Tim KKP) paling atas,
        // lalu tahun terbaru (kode KKP-<tahun>-<nomor>), nomor terbaru di atas
        $meta = $papers->mapWithKeys(function (WorkingPaper $p) use ($user) {
            $roles = array_values(array_diff($p->engagement?->spt ? $p->engagement->spt->rolesOf($user) : [], ['Pembuat SPT']));
            if ($roles === [] && ($p->sections->contains('prepared_by', $user->id) || (int) $p->prepared_by === (int) $user->id || $p->canReview($user))) {
                $roles[] = $p->canReview($user) ? 'Ketua Tim' : 'Penyusun';
            }
            $year = preg_match('/^KKP-(\d{4})-/', (string) $p->wp_code, $m) ? (int) $m[1] : (int) ($p->prepared_date?->year ?? 0);

            return [$p->id => ['roles' => $roles, 'year' => $year]];
        });
        $papers = $papers->sort(fn (WorkingPaper $a, WorkingPaper $b) => [$meta[$a->id]['roles'] === [], $meta[$b->id]['year'], $b->wp_code]
            <=> [$meta[$b->id]['roles'] === [], $meta[$a->id]['year'], $a->wp_code])->values();

        $counts = array_fill_keys(array_keys(WorkingPaper::STATUSES), 0);
        foreach ($papers as $paper) {
            $counts[$paper->status]++;
        }

        return view('working-papers.index', [
            'counts' => $counts,
            'total' => $papers->count(),
            'engagements' => AuditEngagement::openTo($user)->orderBy('engagement_code')->get(['id', 'engagement_code']),
            'selectedEngagement' => (string) $request->query('engagement', ''),
            'canCreate' => $canCreate = $this->creatableEngagements($request->user())->isNotEmpty(),
            // Tombol Buat KKP Baru tampil terkunci bila semua engagement tim sudah memiliki KKP
            'allKkpCreated' => ! $canCreate && $this->lockedEngagements($request->user())->isNotEmpty(),
            // Ketua Tim / Penyelia / Penanggungjawab: Audit Program Completed tetapi KKP belum dibuat Anggota Tim
            'followUps' => $this->followUpEngagements($request->user()),
            'rows' => $papers->map(fn (WorkingPaper $p) => [
                'id' => $p->id,
                'code' => $p->wp_code,
                'year' => (string) $meta[$p->id]['year'],
                'roles' => $meta[$p->id]['roles'],
                'mine' => $meta[$p->id]['roles'] !== [],
                'spt' => $p->engagement?->spt?->nomor_surat,
                // Progres persetujuan per Judul KKP (temuan) oleh Ketua Tim
                'sections' => [
                    'approved' => $p->sections->where('review_status', 'approved')->count(),
                    'submitted' => $p->sections->where('review_status', 'submitted')->count(),
                    'returned' => $p->sections->where('review_status', 'returned')->count(),
                ],
                // Tindakan yang ditunggu dari user login
                'action' => match (true) {
                    $p->canReview($user) && $p->sections->where('review_status', 'submitted')->isNotEmpty() => $p->sections->where('review_status', 'submitted')->count().' Judul KKP menunggu review Anda',
                    $p->sections->where('review_status', 'returned')->contains('prepared_by', $user->id) => 'Judul KKP Anda dikembalikan',
                    default => null,
                },
                'date_label' => $p->prepared_date->locale('id')->translatedFormat('d M Y'),
                'status_hint' => WorkingPaper::STATUSES[$p->status] ?? null,
                // Judul Kertas Kerja = judul (Sasaran) Audit Program engagement; KKP tanpa Audit Program memakai Judul KKP 1
                'title' => $p->engagement?->audit_program_title ?? $p->title,
                'kkp_titles' => max(1, $p->sections->count()),
                'engagement_id' => (string) $p->audit_engagement_id,
                'engagement' => $p->engagement?->engagement_code,
                'area' => $p->area,
                // Penyusun = seluruh "Disiapkan oleh" pada bagian KKP
                'preparer' => $p->sections->pluck('preparer.name')->filter()->unique()->implode(', ') ?: ($p->preparer?->name ?? '-'),
                'creator_role' => $p->creator_role,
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

    /** KKP dibuat oleh Anggota Tim / Ketua Tim SPT engagement, setelah Audit Program Completed; satu KKP per engagement. */
    public function create(Request $request): View
    {
        $user = $request->user();
        $engagements = $this->creatableEngagements($user);
        abort_if($engagements->isEmpty(), 403, match (true) {
            $this->waitingEngagements($user)->isNotEmpty() => Portal::isRiksus()
                ? 'KKP Audit Khusus dapat dibuat setelah SPT disetujui Penanggungjawab.'
                : 'KKP dapat dibuat setelah Audit Program engagement Completed (disetujui Penanggung Jawab dan AP bertanda tangan sudah diunggah).',
            $this->lockedEngagements($user)->isNotEmpty() => 'KKP untuk engagement Anda sudah dibuat. Tambahkan Judul KKP baru melalui Isi / Edit KKP tersebut.',
            default => 'KKP hanya dapat dibuat oleh Anggota Tim atau Ketua Tim pada SPT engagement.',
        });

        return view('working-papers.form', $this->formData(new WorkingPaper([
            'audit_engagement_id' => $request->query('engagement'),
            'prepared_date' => now(),
            'prepared_by' => $user->id,
        ]), $engagements) + [
            // Engagement tim yang KKP-nya sudah dibuat: tampil di dropdown sebagai pilihan nonaktif
            'lockedEngagements' => $this->lockedEngagements($user),
        ]);
    }

    /**
     * Pembuat dicatat dari user yang login. Bila ia Ketua Tim engagement, dirinya otomatis
     * menjadi Ketua Tim & reviewer; bila Penyelia / Anggota Tim, Ketua Tim diambil dari tim pemeriksaan.
     * "Disiapkan oleh" tiap bagian dipilih dari tim pemeriksaan.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->lockSections($request);
        $validated = $this->validatePaper($request);
        $engagement = AuditEngagement::with('spt.anggotaTim', 'spt.penyelia', 'spt.ketuaTim', 'lead')->findOrFail($validated['audit_engagement_id']);

        // Hanya Anggota Tim / Ketua Tim SPT, setelah Audit Program Completed, satu KKP per engagement
        abort_unless(WorkingPaper::isCreatorFor($engagement, $user), 403, 'KKP hanya dapat dibuat oleh Anggota Tim atau Ketua Tim pada SPT engagement.');
        if (! $engagement->readyForKkp()) {
            throw ValidationException::withMessages(['audit_engagement_id' => $engagement->isRiksus()
                ? 'KKP Audit Khusus dapat dibuat setelah SPT disetujui Penanggungjawab.'
                : 'KKP dapat dibuat setelah Audit Program engagement Completed (disetujui Penanggung Jawab dan AP bertanda tangan sudah diunggah).']);
        }
        if ($existing = $engagement->workingPapers()->value('wp_code')) {
            throw ValidationException::withMessages(['audit_engagement_id' => "KKP untuk engagement {$engagement->engagement_code} sudah dibuat ({$existing}). Tambahkan Judul KKP baru melalui Isi / Edit KKP tersebut."]);
        }
        $leaderId = WorkingPaper::teamLeaderId($engagement);
        $role = (int) $leaderId === (int) $user->id ? 'Ketua Tim' : 'Anggota Tim';
        if (! $leaderId) {
            throw ValidationException::withMessages(['audit_engagement_id' => 'Engagement ini belum memiliki Ketua Tim (SPT / Lead Auditor), sehingga reviewer KKP tidak dapat ditentukan.']);
        }
        $this->ensureTeamPreparers($engagement, $validated['sections']);
        $procedure = isset($validated['audit_procedure_id']) ? AuditProcedure::find($validated['audit_procedure_id']) : null;
        // Sasaran, Tujuan, Ruang Lingkup, Identifikasi Resiko, dan Teknik disalin dari Audit Program
        // (Audit Khusus tanpa Audit Program: diisi langsung di form)
        if (! $engagement->isRiksus()) {
            $validated = WorkingPaper::programFields($procedure ? [$procedure] : $engagement->procedures) + $validated;
        }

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
            // DTS terbentuk otomatis dari Judul KKP yang memuat unsur temuan (Draft DTS)
            KkpDtsSync::syncPaper($paper, $user);

            return $paper;
        });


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
        $workingPaper->load(['engagement.department', 'engagement.spt', 'engagement.lead', 'procedure', 'risk', 'preparer', 'reviewer', 'ketuaTim', 'finding', 'sections.preparer', 'sections.reviewer', 'sections.finding', 'attachments.uploader']);
        $user = request()->user();

        return view('working-papers.show', [
            'paper' => $workingPaper,
            // "Edit di Review": isian HASIL ANALISIS yang boleh diedit Ketua Tim (Judul KKP belum disetujui)
            'inlineKeys' => $workingPaper->inlineEditKeys($user),
            'canEdit' => $workingPaper->canEdit($user),
            'canReview' => $workingPaper->canReview($user),
            // Tinjauan ala Google Docs (komponen yang sama dengan review draft SPT)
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
     * Simpan HASIL ANALISIS yang diedit Ketua Tim langsung di mode review ("Edit di Review").
     * Hanya Judul KKP yang belum disetujui; isi dibersihkan seperti form (mention lampiran dipertahankan),
     * Draft DTS ikut tersinkron, komentar tinjauan dijangkar ulang, perubahan dicatat di panel tinjauan
     * (kind = edit) dan diberitahukan kepada penyusun Judul KKP.
     */
    public function inlineUpdate(Request $request, WorkingPaper $workingPaper)
    {
        $user = $request->user();
        $workingPaper->load(['sections.preparer', 'attachments', 'engagement']);
        $allowed = $workingPaper->inlineEditKeys($user);
        abort_if($allowed === [], 403, 'Isi KKP di mode review hanya dapat diedit oleh Ketua Tim untuk Judul KKP yang belum disetujui.');

        $values = $request->validate([
            'values' => ['required', 'array'],
            'values.*' => ['nullable', 'string', 'max:2000000'],
        ])['values'];

        $saved = $workingPaper->attachments->keyBy('id');
        $resolve = fn (string $ref) => ctype_digit($ref) && ($attachment = $saved->get((int) $ref))
            ? ['id' => $attachment->id, 'name' => $attachment->file_name] : null;
        // Mention lampiran tampil dengan URL lampiran di review: dikembalikan ke bentuk tersimpan (#lampiran-{id})
        $attachmentUrl = preg_quote(route('working-papers.attachments.show', [$workingPaper, '__ID__']), '~');
        $attachmentUrl = str_replace('__ID__', '(\d+)', $attachmentUrl);

        $changed = [];
        foreach ($values as $key => $html) {
            if (! in_array($key, $allowed, true) || ! preg_match('~^s(\d+)\.([a-z_]+)$~', $key, $m)) {
                continue;
            }
            $section = $workingPaper->sections->firstWhere('id', (int) $m[1]);
            $html = preg_replace('~href="'.$attachmentUrl.'[^"]*"~', 'href="#lampiran-$1"', (string) $html);
            $value = RichText::syncMentions(RichText::templateFont(RichText::clean($html)), $resolve);
            if ((string) $section->{$m[2]} === (string) $value) {
                continue;
            }
            $section->{$m[2]} = $value;
            $changed[$section->id][] = WorkingPaper::ANALYSIS_SECTIONS[$m[2]];
        }

        if ($changed === []) {
            return response()->json(['ok' => true, 'message' => 'Tidak ada perubahan isi KKP.']);
        }

        $summary = [];
        foreach ($changed as $sectionId => $labels) {
            $section = $workingPaper->sections->firstWhere('id', $sectionId);
            $section->save();
            KkpDtsSync::syncSection($section, $workingPaper, $user);
            $summary[] = "KKP {$section->position} ({$section->title}) · ".implode(', ', $labels);
        }
        $workingPaper->reanchorComments();

        // Log edit di panel tinjauan (bukan komentar: tidak perlu diselesaikan)
        WorkingPaperComment::create([
            'working_paper_id' => $workingPaper->id,
            'user_id' => $user->id,
            'kind' => 'edit',
            'body' => 'Ketua Tim mengubah isi di mode review: '.implode('; ', $summary).'.',
        ]);

        // Penyusun Judul KKP yang diubah diberi tahu
        $preparers = $workingPaper->sections->whereIn('id', array_keys($changed))->pluck('preparer')->filter()->unique('id')
            ->reject(fn ($preparer) => (int) $preparer->id === (int) $user->id);
        if ($preparers->isNotEmpty()) {
            (new AuditActivity(
                'wp',
                'Ketua Tim mengubah isi KKP Anda',
                "{$workingPaper->wp_code} — ".implode('; ', $summary).". Diubah oleh {$user->name} di mode review.",
                route('working-papers.show', $workingPaper),
            ))->sendTo(...$preparers->all());
        }

        $message = 'Perubahan isi KKP dari mode review tersimpan ('.count($changed).' Judul KKP).';
        $request->session()->flash('status', $message);

        return response()->json(['ok' => true, 'message' => $message]);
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

    public function update(Request $request, WorkingPaper $workingPaper): RedirectResponse
    {
        abort_unless($workingPaper->canEdit($request->user()), 403);
        abort_if($workingPaper->isViewOnlyFor($request->user()), 403, 'Penyelia hanya dapat melihat KKP; isian KKP disimpan oleh Anggota Tim atau Ketua Tim.');

        $locked = $this->lockSections($request, $workingPaper);
        $validated = $this->validatePaper($request, $workingPaper);
        $this->ensureTeamPreparers($workingPaper->engagement, $validated['sections'], $locked);
        // Isian dari Audit Program diperbarui mengikuti isi Audit Program terkini; yang belum ada di
        // Audit Program tidak mengosongkan isi KKP yang sudah tersimpan (KKP lama yang diisi manual)
        if (! $workingPaper->isRiksus()) {
            $validated = array_filter(WorkingPaper::programFields($workingPaper->sourceProcedures()), fn ($value) => $value !== null) + $validated;
        }

        $removed = [];
        DB::transaction(function () use ($request, &$validated, &$removed, $workingPaper) {
            $validated = $this->syncAttachments($request, $workingPaper, $validated);
            $workingPaper->fill(collect($validated)->except([...self::NON_COLUMNS, 'audit_engagement_id', 'audit_procedure_id'])->all());
            $workingPaper->save();
            $removed = $this->saveSections($workingPaper, $validated['sections']);
            // Draft DTS mengikuti isi KKP; Judul KKP baru membuat KKP kembali In Progress
            KkpDtsSync::syncPaper($workingPaper, $request->user());
            $workingPaper->refreshStatus();
            // Highlight komentar tinjauan mengikuti teks yang diperbaiki
            $workingPaper->reanchorComments();
        });

        // Judul KKP yang dihapus disebut pada pesan agar terlihat bahwa penghapusan sudah tersimpan
        $message = "Kertas kerja {$workingPaper->wp_code} diperbarui.";
        if ($removed) {
            $message .= ' Judul KKP dihapus: '.implode(', ', array_map(fn ($title) => "\u{201C}{$title}\u{201D}", $removed)).'.';
        }

        return redirect()->route('working-papers.show', $workingPaper)->with('status', $message);
    }

    /**
     * Hapus kertas kerja (Administrator) beserta Draft DTS yang terbentuk darinya.
     * Ditolak bila salah satu temuannya sudah melewati Draft DTS / memiliki rekomendasi.
     */
    public function destroy(WorkingPaper $workingPaper): RedirectResponse
    {
        $sections = $workingPaper->sections()->with('finding')->get();
        $advanced = $sections->pluck('finding')->filter()->reject(fn (Finding $finding) => KkpDtsSync::isDiscardable($finding));
        if ($workingPaper->finding_id || $advanced->isNotEmpty()) {
            return back()->with('error', "Kertas kerja {$workingPaper->wp_code} sudah memiliki temuan DTS yang diproses sehingga tidak dapat dihapus.");
        }

        DB::transaction(function () use ($workingPaper, $sections) {
            $sections->each(fn (WorkingPaperSection $section) => KkpDtsSync::removeSection($section));
            $workingPaper->delete();
        });

        return redirect()->route('working-papers.index')->with('status', "Kertas kerja {$workingPaper->wp_code} dihapus.");
    }

    /**
     * Persetujuan per Judul KKP (temuan):
     * - submit  : penyusun mengajukan Judul KKP-nya (Draft / Dikembalikan → Menunggu approval Ketua Tim);
     * - approve : Ketua Tim menyetujui (juga Judul KKP yang ia susun sendiri);
     * - return  : Ketua Tim mengembalikan untuk perbaikan / membuka kembali yang sudah disetujui (wajib catatan),
     *             selama temuan DTS-nya masih Draft DTS.
     * Status KKP mengikuti seluruh Judul KKP-nya (WorkingPaper::refreshStatus).
     */
    public function reviewSection(Request $request, WorkingPaper $workingPaper, WorkingPaperSection $section): RedirectResponse
    {
        abort_unless((int) $section->working_paper_id === (int) $workingPaper->id, 404);
        $paper = $workingPaper->load('engagement.spt', 'engagement.lead', 'ketuaTim');
        $section->load('preparer', 'finding');
        $user = $request->user();
        $validated = $request->validate([
            'action' => ['required', Rule::in(['submit', 'approve', 'return'])],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $note = $validated['review_note'] ?? null;
        $label = "KKP {$section->position} — {$section->title}";
        $requireKondisi = function () use ($section, $label) {
            if (blank(trim(RichText::plain($section->kondisi)))) {
                throw ValidationException::withMessages(['review' => "Lengkapi HASIL ANALISIS {$label} (minimal Uraian KONDISI) terlebih dahulu."]);
            }
        };
        $preparer = $section->preparer && (int) $section->preparer->id !== (int) $user->id ? [$section->preparer] : [];

        switch ($validated['action']) {
            case 'submit':
                abort_unless($section->canSubmit($user), 403, 'Judul KKP hanya dapat diajukan oleh penyusunnya selama masih Draft / Dikembalikan.');
                $requireKondisi();
                $section->update(['review_status' => 'submitted', 'submitted_at' => now()]);
                // Ketua Tim KKP, atau Ketua Tim SPT engagement bila KKP lama belum mencatatnya
                $leaderId = $paper->ketua_tim_id ?? ($paper->engagement ? WorkingPaper::teamLeaderId($paper->engagement) : null);
                if ($leaderId && (int) $leaderId !== (int) $user->id && ($leader = User::find($leaderId))) {
                    $this->notify($paper, "{$label} menunggu approval Anda", [$leader]);
                }
                $message = "{$label} diajukan untuk disetujui Ketua Tim.";
                break;

            case 'approve':
                abort_unless($paper->canReview($user), 403, 'Hanya Ketua Tim KKP ini yang dapat menyetujui Judul KKP.');
                if ($section->isApproved()) {
                    throw ValidationException::withMessages(['review' => "{$label} sudah disetujui."]);
                }
                $requireKondisi();
                // Isi temuan diselaraskan terakhir kali sebelum Judul KKP terkunci
                KkpDtsSync::syncSection($section, $paper, $user);
                $section->update([
                    'review_status' => 'approved', 'submitted_at' => $section->submitted_at ?? now(),
                    'reviewed_by' => $user->id, 'reviewed_at' => now(), 'review_note' => $note,
                ]);
                // Audit Khusus (tanpa DTS): temuan langsung siap dituangkan ke Laporan Audit
                KkpDtsSync::approveForRiksus($section->finding, $user);
                $this->notify($paper, "{$label} disetujui Ketua Tim", $preparer);
                $message = "{$label} disetujui.".match (true) {
                    ! $section->finding => '',
                    $paper->isRiksus() => " Temuan {$section->finding->nomor_dts} siap dituangkan ke Laporan Audit.",
                    default => " Temuan {$section->finding->nomor_dts} dapat dilanjutkan pada DTS.",
                };
                break;

            default: // return
                abort_unless($paper->canReview($user), 403, 'Hanya Ketua Tim KKP ini yang dapat mengembalikan Judul KKP.');
                if ($section->isOpen()) {
                    throw ValidationException::withMessages(['review' => "{$label} belum diajukan."]);
                }
                // Perbaikan dijelaskan lewat catatan, atau lewat komentar tinjauan terbuka pada Judul KKP ini
                $openComments = $paper->comments()->whereNull('resolved_at')->where('section', 'like', "s{$section->id}.%")->exists();
                if (blank($note) && ($section->isApproved() || ! $openComments)) {
                    throw ValidationException::withMessages(['review_note' => $section->isApproved()
                        ? 'Jelaskan alasan Judul KKP dibuka kembali.'
                        : 'Jelaskan perbaikan yang diperlukan pada catatan, atau beri komentar pada Judul KKP ini di dokumen KKP.']);
                }
                if ($paper->isRiksus()) {
                    KkpDtsSync::reopenForRiksus($section->finding, $user);
                }
                if ($section->finding && $section->finding->dts_stage !== 'Draft DTS') {
                    throw ValidationException::withMessages(['review' => "Temuan {$section->finding->nomor_dts} sudah pada tahap {$section->finding->dts_stage}. Kembalikan DTS ke Draft DTS terlebih dahulu."]);
                }
                $section->update(['review_status' => 'returned', 'reviewed_by' => $user->id, 'reviewed_at' => now(), 'review_note' => $note]);
                $this->notify($paper, "{$label} dikembalikan untuk perbaikan", $preparer);
                $message = "{$label} dikembalikan kepada penyusunnya.";
        }

        $paper->refreshStatus($user);

        return back()->with('status', $message);
    }

    /** Dokumen KKP siap cetak / simpan PDF (format DA-005KKP). */
    public function print(WorkingPaper $workingPaper): View
    {
        return view('working-papers.print', ['paper' => $workingPaper->load(['engagement.department', 'engagement.spt', 'preparer', 'reviewer', 'ketuaTim', 'sections.preparer', 'attachments'])]);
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
            // Audit Khusus (Riksus): Sasaran s.d. Teknik diisi langsung (tanpa Audit Program)
            ...(Portal::isRiksus() ? array_fill_keys(array_keys(WorkingPaper::PROGRAM_FIELDS), ['nullable', 'string', 'max:20000']) : []),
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
                $validated[$field] = RichText::templateFont(RichText::clean($validated[$field]));
            }
        }
        foreach ($validated['sections'] as &$section) {
            foreach (array_keys(WorkingPaper::ANALYSIS_SECTIONS) as $field) {
                if (isset($section[$field])) {
                    $section[$field] = RichText::templateFont(RichText::clean($section[$field]));
                }
            }
        }
        unset($section);
        // Baris baru disamakan (\n) agar posisi highlight komentar tinjauan cocok dengan teks di dokumen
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

    /**
     * Simpan bagian sesuai urutan form: ubah yang ada, tambah yang baru, hapus yang dibuang.
     *
     * @return array<int, string> Judul KKP yang dihapus
     */
    private function saveSections(WorkingPaper $paper, array $sections): array
    {
        $existing = $paper->sections()->get()->keyBy('id');
        $kept = [];

        foreach ($sections as $index => $data) {
            $attributes = collect($data)->except('id')->all() + ['position' => $index + 1];
            $section = $existing->get((int) ($data['id'] ?? 0)) ?? new WorkingPaperSection(['working_paper_id' => $paper->id]);
            $section->fill($attributes)->save();
            $kept[] = $section->id;
        }

        // Judul KKP yang dibuang: Draft DTS-nya ikut dihapus
        $removed = $existing->except($kept);
        $removed->each(fn (WorkingPaperSection $section) => KkpDtsSync::removeSection($section));
        $paper->sections()->whereNotIn('id', $kept)->delete();
        $paper->unsetRelation('sections');
        $paper->syncFirstSection();

        return $removed->sortBy('position')->map(fn (WorkingPaperSection $section) => trim((string) $section->title) ?: 'tanpa judul')->values()->all();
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
                // Ditampilkan sebagai teks (x-text): isian rich text Audit Program dijadikan teks polos
                $values = collect(WorkingPaper::programFields($own ? $paper->sourceProcedures() : $e->procedures))
                    ->map(fn ($value) => $value === null ? null : (RichText::plain($value) ?: null))->all();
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
            // Komentar tinjauan Ketua Tim yang belum selesai, ditampilkan sebagai daftar revisi saat mengisi KKP
            'openComments' => $paper->exists
                ? collect(WorkingPaperReviewController::threads($paper, $user))->where('resolved', false)->values()
                : collect(),
        ];
    }

    private static function engagementsQuery(): Builder
    {
        return AuditEngagement::openTo(request()->user())->with([
            'department', 'lead', 'procedures',
            'spt.penanggungjawab', 'spt.penyelia', 'spt.ketuaTim', 'spt.anggotaTim',
        ])->orderByDesc('start_date');
    }

    /** Engagement tempat user boleh membuat KKP: Anggota Tim / Ketua Tim, Audit Program Completed, KKP belum dibuat. */
    private function creatableEngagements(User $user): Collection
    {
        return static::engagementsQuery()->get()
            ->filter(fn (AuditEngagement $e) => WorkingPaper::canCreateFor($e, $user))
            ->values();
    }

    /**
     * Engagement tim (Anggota Tim / Ketua Tim, Audit Program Completed) yang KKP-nya sudah dibuat,
     * beserta Nomor KKP-nya — ditampilkan nonaktif pada dropdown Buat KKP Baru.
     *
     * @return Collection<int, array{engagement: AuditEngagement, wp_code: string}>
     */
    private function lockedEngagements(User $user): Collection
    {
        return static::engagementsQuery()->with('workingPapers:id,audit_engagement_id,wp_code')->get()
            ->filter(fn (AuditEngagement $e) => $e->workingPapers->isNotEmpty()
                && WorkingPaper::isCreatorFor($e, $user)
                && $e->readyForKkp())
            ->map(fn (AuditEngagement $e) => ['engagement' => $e, 'wp_code' => $e->workingPapers->sortBy('wp_code')->pluck('wp_code')->implode(', ')])
            ->values();
    }

    /**
     * Engagement yang perlu di-follow up: user Ketua Tim, Penyelia, atau Penanggungjawab pada SPT-nya,
     * Audit Program sudah Completed, tetapi Anggota Tim belum membuat KKP.
     * Diurutkan dari yang paling lama menunggu (AP bertanda tangan paling awal diunggah).
     *
     * @return Collection<int, array{engagement: AuditEngagement, completed_at: ?CarbonInterface, waiting_days: ?int}>
     */
    private function followUpEngagements(User $user): Collection
    {
        return static::engagementsQuery()->get()
            ->filter(fn (AuditEngagement $e) => $e->spt !== null
                && in_array((int) $user->id, array_map('intval', array_filter([$e->spt->ketua_tim_id, $e->spt->penyelia_id, $e->spt->penanggungjawab_id])), true)
                && $e->readyForKkp()
                && $e->workingPapers()->doesntExist())
            ->map(function (AuditEngagement $e) {
                $completedAt = $e->procedures->pluck('signed_uploaded_at')->filter()->max();

                return [
                    'engagement' => $e,
                    'completed_at' => $completedAt,
                    'waiting_days' => $completedAt ? (int) $completedAt->copy()->startOfDay()->diffInDays(today()) : null,
                ];
            })
            ->sortBy(fn (array $row) => $row['completed_at']?->timestamp ?? PHP_INT_MAX)
            ->values();
    }

    /** Engagement tempat user Anggota Tim tetapi Audit Program-nya belum Completed. */
    private function waitingEngagements(User $user): Collection
    {
        return static::engagementsQuery()->get()
            ->filter(fn (AuditEngagement $e) => WorkingPaper::isCreatorFor($e, $user) && ! $e->readyForKkp())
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
                'scope' => $procedure->plainText('scope'),
            ])->values()->all(),
        ];
    }

    private function notify(WorkingPaper $paper, string $title, array $recipients): void
    {
        (new AuditActivity('wp', $title, "{$paper->title} — {$paper->engagement->engagement_code}.", route('working-papers.show', $paper)))
            ->sendTo(...$recipients);
    }
}
