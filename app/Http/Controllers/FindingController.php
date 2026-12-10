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
use App\Models\Lhp;
use App\Support\KkpDtsSync;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
        // Penyelia: review lanjutan sekaligus setujui (persetujuan akhir DTS)
        'approve_penyelia' => ['DTS', 'Penyelia'],
        // Tolak Temuan (wajib alasan): Ketua Tim → diteruskan ke Penyelia; Penyelia → Ditolak (final, tidak masuk Laporan)
        'reject_ketua' => ['Draft DTS', 'Ketua Tim'],
        'reject_penyelia' => ['DTS', 'Penyelia'],
    ];

    /** Aksi Tolak Temuan: wajib disertai alasan pada Catatan Review. */
    private const REJECT_ACTIONS = ['reject_ketua', 'reject_penyelia'];

    /**
     * Daftar DTS: satu baris per DTS (1 KKP = 1 DTS), berisi temuan per Judul KKP beserta status
     * approval KKP-nya (belum / sudah disetujui Ketua Tim) dan tombol View. DTS terbentuk otomatis
     * dari KKP (App\Support\KkpDtsSync) — tidak ada pencatatan temuan manual.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $findings = Finding::with(['engagement.procedures', 'engagement.department', 'engagement.spt.anggotaTim', 'engagement.spt.auditPlan',
            'spt.anggotaTim', 'spt.auditPlan', 'department', 'directorates', 'recommendations', 'section'])
            ->visibleTo($user)->orderBy('nomor_dts')->get();

        $items = $findings->map(fn (Finding $f) => [
            'id' => $f->id,
            'group' => $f->audit_engagement_id ? 'e'.$f->audit_engagement_id : 'f'.$f->id,
            'code' => $f->nomor_dts,
            'title' => $f->title,
            'kkp' => $this->kkpState($f),
            'review' => $this->reviewState($f),
            'classification' => $f->classification ?: '-',
            'directorate' => $f->directorate_names ?: null,
            'risk' => $f->risk_level,
            'pic' => $f->pic ?: '-',
            'status' => $f->follow_up_status,
            'stage' => $f->dts_stage,
            'url' => route('findings.show', $f),
            'edit_url' => route('findings.edit', $f),
            'delete_url' => route('findings.destroy', $f),
        ]);

        $rows = $findings->groupBy(fn (Finding $f) => $f->audit_engagement_id ? 'e'.$f->audit_engagement_id : 'f'.$f->id)
            ->map(function (Collection $group, string $key) use ($items, $user) {
                $first = $group->first();
                $engagement = $first->engagement;
                $groupItems = $items->where('group', $key)->values();
                $spt = $engagement?->spt ?? $first->spt;
                // Peran user pada SPT DTS ini (DTS Saya) & temuan yang menunggu tinjauannya (Ketua Tim / Penyelia)
                $roles = $spt ? array_values(array_diff($spt->rolesOf($user), ['Pembuat SPT'])) : [];
                $waiting = $groupItems->filter(fn ($item) => ($item['review']['key'] === 'ketua' && in_array('Ketua Tim', $roles, true))
                    || ($item['review']['key'] === 'penyelia' && in_array('Penyelia', $roles, true)))->count();
                $code = $engagement ? Finding::documentNumber($engagement) : $first->nomor_dts;

                return [
                    'id' => $key,
                    // ID DTS = nomor DTS (mengikuti nomor KKP); Judul = judul (Sasaran) Audit Program engagement
                    'code' => $code,
                    'year' => preg_match('/^DTS-(\d{4})-/', (string) $code, $m) ? $m[1] : (string) ($spt?->listYear() ?? ''),
                    'spt' => $spt?->nomor_surat,
                    'roles' => $roles,
                    'mine' => $roles !== [],
                    'waiting' => $waiting,
                    'risks' => $groupItems->countBy('risk')->all(),
                    'title' => $engagement?->audit_program_title ?? $first->title,
                    'engagement' => $engagement?->engagement_code,
                    'department' => $engagement?->department?->name ?? $first->department?->name ?? '-',
                    'total' => $groupItems->count(),
                    'approved' => $groupItems->where('kkp.key', 'approved')->count(),
                    // Temuan yang sudah disetujui Ketua Tim (termasuk yang sudah disetujui Penyelia)
                    'reviewed' => $groupItems->whereIn('review.key', ['penyelia', 'done'])->count(),
                    'items' => $groupItems->all(),
                    // "Lihat DTS": mode DTS — aksi alur berlaku untuk seluruh temuan dalam DTS
                    'url' => route('findings.show', [$first, 'scope' => 'dts']),
                ];
            })
            // DTS dari SPT tempat user terlibat paling atas, lalu tahun terbaru, nomor terbaru di atas
            ->sort(fn ($a, $b) => [! $a['mine'], $b['year'], $b['code']] <=> [! $b['mine'], $a['year'], $a['code']])
            ->values();

        return view('findings.index', [
            'rows' => $rows,
            'total' => $items->count(),
            'high' => $items->whereIn('risk', ['Extreme', 'High'])->count(),
            'pendingKkp' => $items->where('kkp.key', '!=', 'approved')->count(),
            'counts' => collect(Finding::FOLLOW_UP_STATUSES)->mapWithKeys(fn ($s) => [$s => $items->where('status', $s)->count()]),
        ]);
    }

    /**
     * Status persetujuan KKP atas temuan (kiri pada daftar): key + label (temuan lama tanpa Judul KKP dianggap disetujui).
     * Hanya soal KKP; tinjauan temuan oleh Ketua Tim / Penyelia ada di reviewState().
     */
    private function kkpState(Finding $finding): array
    {
        $status = $finding->working_paper_section_id && $finding->section ? $finding->section->review_status : 'approved';

        return ['key' => $status === 'approved' ? 'approved' : $status, 'label' => [
            'draft' => 'KKP belum diajukan',
            'submitted' => 'Menunggu approval Ketua Tim',
            'returned' => 'KKP dikembalikan',
            'approved' => 'KKP Disetujui',
        ][$status] ?? 'KKP belum diajukan'];
    }

    /**
     * Status tinjauan temuan (kanan pada daftar): sudah ditinjau / disetujui Ketua Tim maupun Penyelia.
     * key: blocked (KKP belum disetujui) · ketua (giliran Ketua Tim) · penyelia (disetujui Ketua Tim, giliran Penyelia) · done (disetujui Penyelia).
     */
    private function reviewState(Finding $finding): array
    {
        return match (true) {
            ! $finding->isKkpApproved() => ['key' => 'blocked', 'label' => 'Menunggu KKP disetujui'],
            (bool) $finding->penyelia_approved_at => ['key' => 'done', 'label' => 'Disetujui Penyelia'],
            $finding->isRejected() => ['key' => 'rejected', 'label' => 'Ditolak Penyelia'],
            $finding->isKetuaRejected() => ['key' => 'penyelia', 'label' => $finding->penyelia_review_started_at
                ? 'Ditolak Ketua Tim · ditinjau Penyelia' : 'Ditolak Ketua Tim · menunggu Penyelia'],
            (bool) $finding->ketua_validated_at => ['key' => 'penyelia', 'label' => $finding->penyelia_review_started_at
                ? 'Disetujui Ketua Tim · ditinjau Penyelia' : 'Disetujui Ketua Tim · menunggu Penyelia'],
            default => ['key' => 'ketua', 'label' => $finding->ketua_review_started_at ? 'Ditinjau oleh Ketua Tim' : 'Menunggu ditinjau Ketua Tim'],
        };
    }

    public function show(Finding $finding): View
    {
        $finding->load(['engagement.spt', 'engagement.department', 'engagement.lead', 'spt', 'department', 'directorate', 'directorates', 'divisions', 'assignedTo', 'createdBy',
            'recommendations', 'workingPaper', 'section.paper', 'section.reviewer', 'documents', 'attachments.uploader', 'ketuaValidator', 'penyeliaApprover', 'finalApprover']);
        $user = request()->user();

        // Engagement & SPT sama untuk seluruh temuan: dipakai bersama agar tidak dimuat per temuan
        $shared = fn ($items) => $items->each(fn (Finding $item) => $item->audit_engagement_id === $finding->audit_engagement_id
            && $item->setRelation('engagement', $finding->engagement));
        $documentFindings = $shared($this->documentFindings($finding));
        $dtsScope = request()->query('scope') === 'dts';
        // Ketua Tim / Penyelia membuka DTS pada tahap gilirannya → tercatat "sedang ditinjau" (riwayat & bar temuan)
        ($dtsScope ? $documentFindings : collect([$finding]))->each(fn (Finding $item) => $item->markReviewStarted($user));
        if (! $dtsScope) {
            $documentFindings = $shared($this->documentFindings($finding));
        }
        // Nama penyetuju / penolak pada panel review
        $documentFindings->loadMissing(['ketuaValidator', 'penyeliaApprover', 'ketuaRejecter', 'penyeliaRejecter']);

        return view('findings.show', [
            'finding' => $finding,
            'roles' => $finding->rolesOf($user),
            'canEdit' => $finding->canEdit($user),
            'holders' => collect($finding->roleHolders())->map(fn ($id) => $id ? User::find($id) : null),
            'documentFindings' => $documentFindings,
            // Dibuka lewat "Lihat DTS": aksi alur untuk seluruh temuan; lewat "View": hanya temuan ini
            'dtsScope' => $dtsScope,
            'eligibleCounts' => collect([...array_keys(self::ACTIONS), 'return'])
                ->mapWithKeys(fn ($action) => [$action => $documentFindings->filter(fn (Finding $item) => static::eligibleFor($item, $action))->count()]),
        ]);
    }

    /** Ubah temuan: Ketua Tim & Anggota Tim selama Draft DTS / DTS, Administrator pada tahap apa pun. */
    /**
     * Form Edit DTS: seluruh temuan dalam DTS yang sama (satu KKP / engagement) dalam satu halaman;
     * temuan yang diklik terbuka. Hak ubah dicek per temuan.
     */
    public function edit(Request $request, Finding $finding): View
    {
        abort_unless($finding->canEdit($request->user()), 403, 'DTS hanya dapat diubah oleh Ketua Tim atau Anggota Tim selama masih Draft DTS / DTS.');
        $finding->load(['engagement.department', 'engagement.lead', 'engagement.spt.ketuaTim', 'engagement.spt.penyelia', 'engagement.spt.anggotaTim']);

        return view('findings.form', $this->formData($finding, $this->documentFindings($finding)->load(['section.paper', 'divisions', 'directorates', 'attachments'])));
    }

    /**
     * Simpan Edit DTS. Form Edit DTS mengirim seluruh temuan sekaligus (findings[{id}][...]): semua temuan
     * divalidasi lebih dahulu, lalu disimpan bersama. Tanpa "findings", isian dianggap satu temuan ini saja.
     */
    public function update(Request $request, Finding $finding): RedirectResponse
    {
        $user = $request->user();
        if (! $request->has('findings')) {
            abort_unless($finding->canEdit($user), 403, 'DTS hanya dapat diubah oleh Ketua Tim atau Anggota Tim selama masih Draft DTS / DTS.');
            $this->saveFinding($finding, $this->validateEdit($request, $finding), $request);

            return redirect()->route('findings.show', $finding)->with('status', "Temuan {$finding->nomor_dts} diperbarui.");
        }

        abort_unless($finding->canEdit($user), 403, 'DTS hanya dapat diubah oleh Ketua Tim atau Anggota Tim selama masih Draft DTS / DTS.');
        $findings = $this->documentFindings($finding)->keyBy('id');
        $files = $request->file('findings', []);
        $jobs = [];
        $errors = [];
        foreach ((array) $request->input('findings', []) as $id => $data) {
            $item = $findings->get((int) $id);
            // Temuan lain di luar DTS ini / yang tidak dapat diubah user diabaikan
            if (! $item || ! is_array($data) || ! $item->canEdit($user)) {
                continue;
            }
            $sub = Request::create($request->url(), 'PUT', $data, [], is_array($files[$id] ?? null) ? $files[$id] : []);
            $sub->setUserResolver(fn () => $user);
            try {
                $jobs[] = [$item, $this->validateEdit($sub, $item), $sub];
            } catch (ValidationException $e) {
                foreach ($e->errors() as $key => $messages) {
                    $errors["findings.{$id}.{$key}"] = array_map(fn ($message) => "{$item->nomor_dts}: {$message}", $messages);
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($jobs) {
            foreach ($jobs as [$item, $validated, $sub]) {
                $this->saveFinding($item, $validated, $sub);
            }
        });

        return redirect()->route('findings.show', $finding)
            ->with('status', 'DTS '.Finding::documentNumber($finding->engagement).' diperbarui ('.count($jobs).' temuan).');
    }

    /**
     * Unggah gambar dari editor DTS (chart / tangkapan layar yang ditempel): penyusun DTS yang boleh mengubah temuan.
     * Disimpan bersama gambar editor Laporan dan dibuka lewat route lhps.images.show (hak akses mengikuti DTS / Laporan pemuatnya).
     */
    public function uploadImage(Request $request, Finding $finding)
    {
        abort_unless($finding->canEdit($request->user()), 403, 'DTS hanya dapat diubah oleh Ketua Tim atau Anggota Tim selama masih Draft DTS / DTS.');
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:png,jpg,jpeg,gif,webp']], [
            'file.mimes' => 'Gambar harus berformat PNG, JPG, GIF, atau WEBP.',
            'file.max' => 'Ukuran gambar maksimal 5 MB.',
        ]);

        $file = $request->file('file');
        $name = Str::random(32).'.'.strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $file->storeAs(Lhp::IMAGE_DIR, $name, Lhp::IMAGE_DISK);

        return response()->json(['location' => route('lhps.images.show', $name, false)]);
    }

    /** Validasi satu temuan; judul & uraian tetap mengikuti KKP selama Judul KKP-nya belum disetujui Ketua Tim. */
    private function validateEdit(Request $request, Finding $finding): array
    {
        if (! $finding->isKkpApproved()) {
            $request->merge($finding->only(KkpDtsSync::KKP_FIELDS));
        }
        // Isian editor (seperti KKP): HTML dibersihkan (tag & gaya aman, gambar/chart, tabel); jenis & ukuran huruf
        // pilihan penyusun tetap, format bawaan tempelan mengikuti template. Editor kosong menjadi null (wajib diisi).
        foreach (Finding::RICH_FIELDS as $field) {
            if ($request->has($field) && is_string($request->input($field))) {
                $request->merge([$field => RichText::templateFont(RichText::clean($request->input($field), true))]);
            }
        }
        $validated = $this->validateFinding($request, $finding);
        if ($finding->engagement) {
            $this->ensureTeamMember($finding->engagement, $validated['assigned_to'] ?? null);
        }

        return $validated;
    }

    /** Simpan isian satu temuan (kolom, Direktorat / Group Divisi, lampiran) dan catat riwayat bila berubah. */
    private function saveFinding(Finding $finding, array $validated, Request $request): void
    {
        $divisionIds = $validated['division_ids'] ?? [];
        $directorateIds = $validated['directorate_ids'] ?? [];
        $removeIds = $validated['remove_attachments'] ?? [];
        // KKP sumber isi otomatis ditautkan bila temuan belum punya KKP dan KKP itu belum menjadi temuan lain
        if (! empty($validated['working_paper_id']) && ! $finding->workingPaper) {
            WorkingPaper::whereKey($validated['working_paper_id'])->whereNull('finding_id')
                ->where('audit_engagement_id', $finding->audit_engagement_id)->update(['finding_id' => $finding->id]);
        }
        unset($validated['audit_engagement_id'], $validated['working_paper_id'], $validated['division_ids'], $validated['directorate_ids'], $validated['attachments'], $validated['remove_attachments']);
        $finding->fill($validated + ['directorate_id' => $directorateIds[0] ?? null]);
        $divisionsChanged = array_filter($finding->divisions()->sync($divisionIds)) !== [];
        $divisionsChanged = array_filter($finding->directorates()->sync($directorateIds)) !== [] || $divisionsChanged;
        $removed = $removeIds ? $finding->attachments()->whereKey($removeIds)->get()->each(fn ($file) => $file->forceDelete())->count() : 0;
        $added = $this->storeAttachments($finding, $request->file('attachments', []), $request->user()->id);
        $changed = $finding->isDirty() || $divisionsChanged || $removed || $added;
        if ($changed) {
            $finding->logHistory('DTS diperbarui', $request->user());
        }
        $finding->save();
        if ($changed) {
            $this->notify($finding, 'DTS diperbarui', "Diubah oleh {$request->user()->name}", ['Ketua Tim']);
        }
    }

    /** Hapus temuan (Administrator) beserta rekomendasi dan lampirannya. */
    public function destroy(Finding $finding): RedirectResponse
    {
        WorkingPaper::where('finding_id', $finding->id)->update(['finding_id' => null]);
        $finding->attachments()->get()->each(fn ($file) => $file->forceDelete());
        $finding->delete();

        return redirect()->route('findings.index')->with('status', "Temuan {$finding->nomor_dts} dihapus.");
    }

    /**
     * Alur dokumen DTS:
     * Draft DTS —(Ketua Tim: review = review awal sekaligus validasi)→ DTS
     * —(Penyelia: setujui = persetujuan akhir DTS)→ Persetujuan. Penanggungjawab hanya melihat DTS.
     * "return" mengembalikan ke Draft DTS (wajib catatan), "note" mencatat arahan tanpa mengubah tahap.
     *
     * scope=dts (dibuka lewat "Lihat DTS"): aksi berlaku untuk seluruh temuan dalam DTS yang memenuhi syarat;
     * tanpa scope (dibuka lewat "View" satu temuan): aksi hanya untuk temuan ini.
     */
    public function workflow(Request $request, Finding $finding): RedirectResponse
    {
        $finding->load(['engagement.spt', 'spt']);
        $user = $request->user();
        $validated = $request->validate([
            'action' => ['required', Rule::in([...array_keys(self::ACTIONS), 'return', 'note'])],
            'note' => ['nullable', 'string', 'max:3000'],
            'scope' => ['nullable', Rule::in(['dts'])],
        ]);
        $action = $validated['action'];
        $note = $validated['note'] ?? null;
        $roles = $finding->rolesOf($user);

        if (($validated['scope'] ?? null) === 'dts') {
            return $this->workflowDts($finding, $action, $note, $user, $roles);
        }

        $this->authorizeAction($action, $note, $roles);
        if (isset(self::ACTIONS[$action]) && $finding->dts_stage !== self::ACTIONS[$action][0]) {
            throw ValidationException::withMessages(['action' => "Aksi tidak tersedia pada tahap {$finding->dts_stage}."]);
        }
        if ($action === 'return') {
            abort_if(in_array($finding->dts_stage, ['Draft DTS', 'Persetujuan'], true), 422, 'DTS tidak dapat dikembalikan dari tahap ini.'); // DTS / Ditolak
        }

        [$title, $recipients] = $this->applyAction($finding, $action, $user, $note);
        if ($title) {
            $this->notify($finding, $title, $note, $recipients);
        }

        return back()->with('status', match ($action) {
            'return' => "{$finding->nomor_dts} dikembalikan ke Draft DTS.",
            'note' => 'Catatan ditambahkan pada riwayat DTS.',
            default => "{$finding->nomor_dts}: {$finding->dts_history[array_key_last($finding->dts_history)]['action']}.",
        });
    }

    /** Aksi untuk seluruh temuan DTS yang memenuhi syarat (dibuka lewat "Lihat DTS"). */
    private function workflowDts(Finding $finding, string $action, ?string $note, User $user, array $roles): RedirectResponse
    {
        $this->authorizeAction($action, $note, $roles);
        $eligible = $this->documentFindings($finding)->filter(fn (Finding $item) => static::eligibleFor($item, $action))->values();
        if ($eligible->isEmpty()) {
            throw ValidationException::withMessages(['action' => 'Tidak ada temuan dalam DTS ini yang dapat diproses dengan aksi tersebut.']);
        }

        $done = collect();
        $notice = null;
        DB::transaction(function () use ($eligible, $action, $user, $note, &$done, &$notice) {
            foreach ($eligible as $item) {
                try {
                    [$title, $recipients] = $this->applyAction($item->load(['engagement.spt', 'spt']), $action, $user, $note);
                    $done->push($item);
                    $notice ??= [$title, $recipients];
                } catch (ValidationException) {
                    // Temuan yang belum memenuhi syarat dilewati
                }
            }
        });
        if ($done->isEmpty()) {
            throw ValidationException::withMessages(['action' => 'Tidak ada temuan dalam DTS ini yang memenuhi syarat untuk aksi tersebut.']);
        }

        // Satu notifikasi untuk seluruh temuan yang diproses
        $codes = $done->pluck('nomor_dts')->implode(', ');
        if ($notice && $notice[0]) {
            $this->notify($done->first(), "{$notice[0]} ({$done->count()} temuan)", trim(($note ? "{$note} · " : '')."Temuan: {$codes}"), $notice[1]);
        }
        $label = [
            'to_dts' => 'Temuan disetujui Ketua Tim',
            'approve_penyelia' => 'Disetujui Penyelia',
            'return' => 'Dikembalikan ke Draft DTS',
            'note' => 'Catatan ditambahkan',
            'reject_ketua' => 'Temuan ditolak Ketua Tim (diteruskan ke Penyelia)',
            'reject_penyelia' => 'Temuan ditolak Penyelia',
        ][$action];

        return back()->with('status', "{$label}: {$done->count()} temuan ({$codes}).");
    }

    /** Peran & catatan yang dibutuhkan suatu aksi. */
    private function authorizeAction(string $action, ?string $note, array $roles): void
    {
        if (in_array($action, ['return', 'note'], true)) {
            // Penanggungjawab hanya melihat DTS: catatan & pengembalian oleh tim pemeriksaan (Anggota Tim, Ketua Tim, Penyelia)
            abort_unless(array_intersect($roles, ['Anggota Tim', 'Ketua Tim', 'Penyelia']), 403, 'Anda bukan anggota tim pemeriksaan temuan ini.');
            if (blank($note)) {
                throw ValidationException::withMessages(['note' => $action === 'return' ? 'Jelaskan koreksi yang diperlukan.' : 'Catatan tidak boleh kosong.']);
            }
            if ($action === 'return') {
                abort_unless(array_intersect($roles, ['Ketua Tim', 'Penyelia']), 403, 'Hanya Ketua Tim atau Penyelia yang dapat mengembalikan DTS.');
            }

            return;
        }
        $role = self::ACTIONS[$action][1];
        abort_unless(in_array($role, $roles, true), 403, "Aksi ini merupakan kewenangan {$role}.");
        if (in_array($action, self::REJECT_ACTIONS, true) && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Jelaskan alasan penolakan temuan pada Catatan Review.']);
        }
    }

    /** Temuan dapat diproses dengan aksi ini (tahap & syarat terpenuhi) — dipakai mode DTS dan hitungan tombol. */
    public static function eligibleFor(Finding $item, string $action): bool
    {
        return match ($action) {
            'to_dts' => $item->dts_stage === 'Draft DTS' && $item->isKkpApproved(),
            'approve_penyelia' => $item->dts_stage === 'DTS' && ! $item->penyelia_approved_at,
            'reject_ketua' => $item->dts_stage === 'Draft DTS' && $item->isKkpApproved(),
            'reject_penyelia' => $item->dts_stage === 'DTS' && ! $item->penyelia_approved_at,
            'return' => in_array($item->dts_stage, ['DTS', 'Ditolak'], true),
            'note' => true,
            default => false,
        };
    }

    /**
     * Jalankan satu aksi pada satu temuan (tahap sudah dicek pemanggil). Mengembalikan [judul notifikasi, peran penerima]
     * atau [null, []] bila tidak ada notifikasi (catatan).
     */
    private function applyAction(Finding $finding, string $action, User $user, ?string $note): array
    {
        if ($action === 'note') {
            $finding->logHistory('Catatan / arahan', $user, $note);
            $finding->save();

            return [null, []];
        }
        if ($action === 'return') {
            $finding->fill([
                'dts_stage' => 'Draft DTS',
                'ketua_validated_by' => null, 'ketua_validated_at' => null,
                'penyelia_approved_by' => null, 'penyelia_approved_at' => null,
                // Ditinjau ulang dari awal: tanda "sedang ditinjau" & penolakan direset
                'ketua_review_started_at' => null, 'penyelia_review_started_at' => null,
                'ketua_rejected_by' => null, 'ketua_rejected_at' => null,
                'penyelia_rejected_by' => null, 'penyelia_rejected_at' => null,
            ]);
            $finding->logHistory('Dikembalikan untuk perbaikan', $user, $note);
            $finding->save();

            return ['DTS dikembalikan untuk perbaikan', ['Anggota Tim']];
        }
        if ($finding->dts_stage !== self::ACTIONS[$action][0]) {
            throw ValidationException::withMessages(['action' => "Aksi tidak tersedia pada tahap {$finding->dts_stage}."]);
        }

        switch ($action) {
            case 'to_dts':
                // DTS baru dapat dilanjutkan (dan kelak menjadi laporan) setelah KKP atas temuan ini disetujui Ketua Tim
                if (! $finding->isKkpApproved()) {
                    throw ValidationException::withMessages(['action' => 'KKP atas temuan ini belum disetujui Ketua Tim. Ajukan dan setujui Judul KKP-nya terlebih dahulu.']);
                }
                // Review Ketua Tim = review awal sekaligus validasi DTS (tidak ada langkah validasi terpisah)
                $finding->fill(['dts_stage' => 'DTS', 'ketua_validated_by' => $user->id, 'ketua_validated_at' => now(),
                    'ketua_rejected_by' => null, 'ketua_rejected_at' => null]);
                $finding->logHistory('Ditinjau & disetujui Ketua Tim — naik ke DTS', $user, $note);
                $message = ['Temuan DTS disetujui Ketua Tim — menunggu ditinjau Penyelia', ['Anggota Tim', 'Penyelia']];
                break;

            case 'reject_ketua':
                // Ditolak Ketua Tim → tetap diteruskan ke Penyelia untuk ditinjau (Penyelia menolak atau tetap menyetujui)
                if (! $finding->isKkpApproved()) {
                    throw ValidationException::withMessages(['action' => 'KKP atas temuan ini belum disetujui Ketua Tim. Ajukan dan setujui Judul KKP-nya terlebih dahulu.']);
                }
                $finding->fill(['dts_stage' => 'DTS', 'ketua_validated_by' => null, 'ketua_validated_at' => null,
                    'ketua_rejected_by' => $user->id, 'ketua_rejected_at' => now()]);
                $finding->logHistory('Ditolak Ketua Tim — diteruskan ke Penyelia', $user, $note);
                $message = ['Temuan DTS ditolak Ketua Tim — menunggu ditinjau Penyelia', ['Anggota Tim', 'Penyelia']];
                break;

            case 'reject_penyelia':
                if ($finding->penyelia_approved_at) {
                    throw ValidationException::withMessages(['action' => 'DTS sudah disetujui Penyelia.']);
                }
                // Keputusan akhir: temuan tidak masuk Laporan & Matriks Tindak Lanjut (dapat dikembalikan ke Draft DTS)
                $finding->fill(['dts_stage' => 'Ditolak', 'penyelia_rejected_by' => $user->id, 'penyelia_rejected_at' => now()]);
                $finding->logHistory('Ditolak Penyelia — temuan tidak dilanjutkan ke Laporan', $user, $note);
                $message = ['Temuan DTS ditolak Penyelia', ['Anggota Tim', 'Ketua Tim']];
                break;

            default: // approve_penyelia — persetujuan Penyelia sekaligus persetujuan akhir DTS
                if ($finding->penyelia_approved_at) {
                    throw ValidationException::withMessages(['action' => 'DTS sudah disetujui Penyelia.']);
                }
                $finding->fill([
                    'dts_stage' => 'Persetujuan',
                    'status' => in_array($finding->status, ['DTS_DRAFT', null], true) ? 'DTS_ISSUED' : $finding->status,
                    'penyelia_approved_by' => $user->id,
                    'penyelia_approved_at' => now(),
                    'final_approved_by' => $user->id,
                    'final_approved_at' => now(),
                ]);
                $finding->logHistory('Disetujui Penyelia — DTS final', $user, $note);
                $message = ['DTS disetujui Penyelia — siap dituangkan ke Laporan & Matriks Tindak Lanjut', ['Anggota Tim', 'Ketua Tim']];
        }

        // Rekomendasi tidak lagi dibuat dari DTS: menu Recommendations diisi dari Matriks Tindak Lanjut Laporan,
        // saat Laporan bertanda tangan diunggah (Lhp::syncRecommendations()).
        $finding->save();

        return $message;
    }

    /**
     * Dokumen DTS siap cetak (landscape, format DA-006DTS).
     * - scope=dts (dari "Lihat DTS"): hanya temuan yang sudah disetujui Penyelia (DTS final).
     * - tanpa scope (dari "View" temuan): hanya temuan yang sedang dibuka.
     * Nomor "TEMUAN NO." tetap mengikuti urutan temuan dalam DTS (sama dengan Kode Temuan).
     */
    public function print(Request $request, Finding $finding): View
    {
        $finding->load(['engagement.spt', 'engagement.department', 'spt']);
        $all = $this->documentFindings($finding)->values();
        $numbers = $all->mapWithKeys(fn (Finding $item, int $index) => [$item->id => $index + 1]);
        $dtsScope = $request->query('scope') === 'dts';

        return view('findings.print', [
            'finding' => $finding,
            'dtsScope' => $dtsScope,
            'documentFindings' => $dtsScope
                ? $all->filter(fn (Finding $item) => (bool) $item->penyelia_approved_at)->values()
                : $all->where('id', $finding->id)->values(),
            'findingNumbers' => $numbers->all(),
        ]);
    }

    /** Seluruh temuan dalam DTS yang sama (satu engagement), urut sesuai kolom NO. */
    private function documentFindings(Finding $finding): Collection
    {
        return $finding->audit_engagement_id
            ? Finding::with(['department', 'section'])->where('audit_engagement_id', $finding->audit_engagement_id)->orderBy('nomor_dts')->orderBy('id')->get()
            : new EloquentCollection([$finding]);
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
            // Risk Rating & Klasifikasi Temuan hanya pilihan template DTS revisi
            'severity' => ['required', Rule::in(array_keys(Finding::RISK_RATINGS))],
            'directorate_ids' => ['nullable', 'array'],
            'directorate_ids.*' => ['distinct', Rule::in(Directorate::options($finding?->directorates->pluck('id')->all())->pluck('id')->all())],
            'division_ids' => ['nullable', 'array'],
            'division_ids.*' => ['distinct', Rule::in(Department::options($finding?->divisions->pluck('id')->all())->pluck('id')->all())],
            'classification' => ['required', Rule::in(config('findings.classifications'))],
            'attachments' => ['nullable', 'array:'.implode(',', array_keys(Finding::ATTACHMENT_SECTIONS))],
            'attachments.*' => ['array', 'max:10'],
            'attachments.*.*' => ['file', 'max:20480', 'mimes:'.implode(',', AuditDocument::FILE_TYPES)],
            'remove_attachments' => ['nullable', 'array'],
            'remove_attachments.*' => ['integer'],
            'pic' => ['required', 'string', 'max:255'],
            'potensi_exposure' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            // Isian editor berupa HTML (tabel, gambar): batas panjang lebih longgar, sama dengan KKP
            'kondisi' => ['required', 'string', 'max:200000'],
            'kriteria' => ['required', 'string', 'max:200000'],
            'sebab' => ['required', 'string', 'max:200000'],
            'akibat' => ['required', 'string', 'max:200000'],
            'rekomendasi' => ['required', 'string', 'max:200000'],
            'tanggapan_auditee' => ['nullable', 'string', 'max:200000'],
            'rencana_tindak_lanjut' => ['nullable', 'string', 'max:200000'],
            // Kesimpulan (teks bebas): Temuan & Rekomendasi — sumber Matriks Tindak Lanjut di Laporan Audit
            'kesimpulan_temuan' => ['nullable', 'string', 'max:10000'],
            'kesimpulan_rekomendasi' => ['nullable', 'string', 'max:10000'],
            // Target Waktu tidak lagi diisi di DTS: ditetapkan di Laporan (LHP, tabel Matriks Tindak Lanjut)
        ], [
            'audit_engagement_id.required' => 'Engagement (judul pemeriksaan) wajib dipilih.',
            'title.required' => 'Judul temuan wajib diisi.',
            'classification.required' => 'Klasifikasi Temuan wajib dipilih.',
            'classification.in' => 'Klasifikasi Temuan tidak dikenal.',
            'audit_funding.in' => 'Audit Finding tidak dikenal.',
            'department_id.required' => 'Unit / Divisi Auditee wajib dipilih.',
            'department_id.exists' => 'Unit / Divisi Auditee harus dipilih dari daftar Group Divisi aktif.',
            'directorate_ids.*.in' => 'Direktorat harus dipilih dari daftar Direktorat aktif.',
            'division_ids.*.in' => 'Group Divisi harus dipilih dari daftar Group Divisi aktif.',
            'severity.in' => 'Risk Rating harus Extreme, High, Medium, atau Low.',
            'potensi_exposure.numeric' => 'Potensi Exposure harus berupa angka (Rupiah).',
            'attachments.*.max' => 'Maksimal 10 file per bagian.',
            'attachments.*.*.mimes' => "Lampiran harus berformat {$fileTypes}.",
            'attachments.*.*.max' => 'Ukuran lampiran maksimal 20 MB per file.',
            'pic.required' => 'Unit / PIC Penanggung Jawab (Auditi) wajib diisi.',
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

    /** @param  Collection<int, Finding>  $items  seluruh temuan dalam DTS ini */
    private function formData(Finding $finding, Collection $items): array
    {
        return [
            'finding' => $finding,
            'items' => $items,
            // Pilihan aktif + nilai yang sudah tersimpan pada temuan-temuan ini (walau sudah nonaktif)
            'departments' => Department::options($items->pluck('department_id')->filter()->all()),
            'directorates' => Directorate::options($items->flatMap(fn (Finding $f) => $f->directorates->pluck('id'))->all()),
            'divisions' => Department::options($items->flatMap(fn (Finding $f) => $f->divisions->pluck('id'))->all()),
            'fundingOptions' => collect(config('findings.audit_funding', []))->merge($items->pluck('audit_funding'))->filter()->unique()->values()->all(),
            'classificationOptions' => config('findings.classifications'),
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
