<?php

namespace App\Http\Controllers;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\Spt;
use App\Models\SptComment;
use App\Models\User;
use App\Notifications\AuditActivity;
use App\Services\CalendarNotAvailableException;
use App\Services\WorkDayCalculator;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SptController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $spts = Spt::with(['department', 'penanggungjawab', 'penyelia', 'ketuaTim', 'anggotaTim', 'auditPlan'])
            ->withCount(['comments as open_comments_count' => fn ($q) => $q->whereNull('resolved_at')])
            ->latest()
            ->get()
            ->each(function (Spt $spt) use ($user) {
                $spt->setAttribute('list_year', $spt->listYear());
                $spt->setAttribute('my_roles', $spt->rolesOf($user));
            })
            // SPT yang melibatkan user login (Penanggungjawab, Penyelia, Ketua/Anggota Tim, pembuat) di atas,
            // lalu tahun terbaru → tanggal surat terbaru
            ->sort(fn (Spt $a, Spt $b) => [empty($a->my_roles), $b->list_year, $b->tanggal_surat?->timestamp ?? 0, $b->id]
                <=> [empty($b->my_roles), $a->list_year, $a->tanggal_surat?->timestamp ?? 0, $a->id])
            ->values();
        $auditPlans = Portal::isRiksus() ? collect() : AuditPlan::with(['division', 'auditor', 'penyelia'])
            ->withCount('spts')
            // Pilihan "Add Draft Annual Audit": hanya yang Planned dan In Progress
            ->whereIn('status', ['Planned', 'In Progress'])
            ->orderByDesc('fiscal_year')->orderByDesc('nomor_pkpt')
            ->get();

        return view('spt.index', compact('spts', 'auditPlans'));
    }

    public function create(Request $request)
    {
        // Ketua Tim & Anggota Tim dipilih Penyelia dari user mana pun selain Super Admin & Administrator
        // (portal Audit Khusus: hanya akun ber-Akses Riksus)
        $users = self::teamCandidates()->orderBy('first_name')->get();
        $riksus = Portal::isRiksus();

        // Draft dari Annual Audit: tipe SPT, perihal, unit kerja, ketua tim, dan periode diambil dari rencana
        $auditPlan = ! $riksus && $request->filled('audit_plan')
            ? AuditPlan::with(['division', 'auditor'])->findOrFail($request->query('audit_plan'))
            : null;

        // Group Divisi aktif + Group Divisi Annual Audit-nya (walau sudah nonaktif)
        $departments = Department::options($auditPlan?->division_id);
        // Satu Annual Audit hanya dapat menjadi dasar satu SPT
        if ($auditPlan && $auditPlan->spts()->exists()) {
            return redirect()->route('spt.index')->with('error', 'Annual Audit '.$auditPlan->nomor_pkpt.' sudah memiliki SPT, sehingga tidak dapat dibuatkan SPT kedua.');
        }
        // SPT hanya dibuat dari Annual Audit ("Add Draft Annual Audit"), oleh Penyelia yang ditetapkan
        // pada Annual Audit tersebut; tidak ada SPT tanpa Annual Audit
        // Portal Audit Khusus: SPT Pemeriksaan Khusus dibuat langsung (dasar: IOC), tanpa Annual Audit
        if (! $auditPlan && ! $riksus) {
            return redirect()->route('spt.index')->with('error', 'SPT dibuat lewat tombol "Add Draft Annual Audit": pilih Annual Audit yang menjadi dasar SPT.');
        }
        abort_if($auditPlan && ! $auditPlan->canCreateSpt($request->user()), 403, 'Draft SPT dari Annual Audit ini hanya dapat dibuat oleh Penyelia yang ditetapkan pada Annual Audit.');

        $sptType = $riksus ? 'DA-003SPT' : ($auditPlan ? $auditPlan->sptType() : $request->query('type', 'DA-001SPT'));
        if (! in_array($sptType, ['DA-001SPT', 'DA-002SPT', 'DA-003SPT'], true)) {
            $sptType = 'DA-001SPT';
        }

        $typeLabel = self::typeLabel($sptType);

        $year = $auditPlan?->fiscal_year ?: date('Y');

        // Tanggal selesai = 90 hari kerja dari tanggal mulai (berdasarkan Kalender Kerja)
        $defaultStart = $auditPlan?->start_date?->toImmutable() ?? now()->startOfDay();
        $calendarWarning = null;
        try {
            $defaultEnd = app(WorkDayCalculator::class)->endDate($defaultStart, Spt::DURATION_WORK_DAYS);
        } catch (CalendarNotAvailableException $e) {
            $defaultEnd = null;
            $calendarWarning = $e->getMessage();
        }
        // Periode Annual Audit yang diubah manual (di luar 90 hari kerja) ikut dibawa ke draft SPT
        $defaultEnd = $auditPlan?->end_date?->toImmutable() ?? $defaultEnd;
        // Tanggal pada isi SPT ditulis panjang: "09 Oktober 2026"
        $startLabel = $defaultStart->locale('id')->translatedFormat('d F Y');
        $endLabel = $defaultEnd ? $defaultEnd->locale('id')->translatedFormat('d F Y') : '..................';
        $countNext = sprintf('%03d', Spt::count() + 1);

        // Customize default format per SPT Type according to official Lampiran templates
        if ($sptType === 'DA-002SPT') {
            $generatedNomor = "CITILINK/JKTDAQG/ATT-{$countNext}/{$year}";
            $defaultMenimbang = 'Bahwa perlunya dilakukan Audit Tujuan Tertentu atas Audit Internal Kepatuhan Operasional & Manajemen Risiko untuk memastikan kecukupan internal control dan mitigasi resiko dalam pengelolaannya.';
            // Mengikuti template resmi DA-002SPT: Memperhatikan satu paragraf, Untuk berupa paragraf
            $defaultMengingat = 'Undang-Undang Republik Indonesia Nomor 19 tahun 2003 tanggal 19 Juni 2003 tentang Badan Usaha Milik Negara';
            $defaultMemutuskan = "Melakukan Audit Tujuan Tertentu terhadap Audit Internal Kepatuhan Operasional & Manajemen Risiko.\nDengan waktu pelaksanaan tugas mulai tanggal {$startLabel} sampai dengan tanggal {$endLabel}.\n\nAgar pemeriksaan ini berjalan lancar maka kepada Divisi terkait supaya membantu sepenuhnya.";
        } elseif ($sptType === 'DA-003SPT') {
            // Nomor SPT Audit Khusus dibedakan agar tidak bentrok dengan SPT Reguler (tetap dapat diubah di form)
            $generatedNomor = $riksus ? "CITILINK/JKTDZQG/ST-RIKSUS-{$countNext}/{$year}" : "CITILINK/JKTDZQG/ST-{$countNext}/{$year}";
            $defaultMenimbang = "a. Bahwa berdasarkan indikasi potensi ketidaksesuaian operasional maka dipandang perlu untuk dilanjutkan dengan Pemeriksaan Khusus.\nb. Bahwa berdasarkan pertimbangan sebagaimana dimaksud dalam huruf a, nama-nama yang tercantum dalam Surat Tugas mampu dan cakap untuk melaksanakan tugas sebagaimana dimaksud.";
            // Mengikuti template resmi DA-003SPT: Menimbang & Memperhatikan berbutir a./b., Untuk berupa paragraf
            $defaultMengingat = "a. Undang-Undang Republik Indonesia Nomor 19 tahun 2003 tanggal 19 Juni 2003 tentang Badan Usaha Milik Negara\nb. IOC Review Bukti Awal Nomor IOC/IA/{$year}/001 tentang Penelusuran Bukti Awal Operasional";
            $defaultMemutuskan = "Melakukan Pemeriksaan Khusus terhadap Audit Internal Kepatuhan Operasional & Manajemen Risiko.\nDengan waktu pelaksanaan tugas mulai tanggal {$startLabel} sampai dengan tanggal {$endLabel}.\n\nAgar pemeriksaan ini berjalan lancar maka kepada Divisi terkait supaya membantu sepenuhnya.";
        } else {
            // Default DA-001SPT - PKPT
            $generatedNomor = "CITILINK/JKTDZQG/ST-{$countNext}/{$year}";
            $defaultMenimbang = 'Bahwa perlunya dilakukan Pemeriksaan Audit Internal Kepatuhan Operasional & Manajemen Risiko untuk memastikan pengelolaannya sudah berjalan dengan efisien, efektif dan ekonomis, serta sesuai dengan tata kelola yang telah ditetapkan oleh Perusahaan.';
            // Mengikuti template resmi DA-001SPT: Memperhatikan berbutir a./b., Untuk berupa paragraf
            $defaultMengingat = "a. Undang-Undang Republik Indonesia Nomor 19 tahun 2003 tanggal 19 Juni 2003 tentang Badan Usaha Milik Negara\nb. Program Kerja Pengawasan Tahunan (PKPT) Divisi Internal Audit tahun {$year}.";
            $defaultMemutuskan = "Melakukan Pemeriksaan terhadap Audit Internal Kepatuhan Operasional & Manajemen Risiko.\nDengan waktu pelaksanaan tugas mulai tanggal {$startLabel} sampai dengan tanggal {$endLabel}.\n\nAgar pemeriksaan ini berjalan lancar maka kepada Divisi terkait supaya membantu sepenuhnya.";
        }

        // Objek pemeriksaan pada teks template diganti dengan judul Annual Audit
        $draft = [
            'perihal' => 'Audit Internal Kepatuhan Operasional & Manajemen Risiko',
            'department_id' => null,
            'ketua_tim_id' => null,
        ];
        if ($auditPlan) {
            $object = $auditPlan->title.($auditPlan->division ? " pada {$auditPlan->division->name}" : '');
            [$defaultMenimbang, $defaultMemutuskan] = str_replace(
                'Audit Internal Kepatuhan Operasional & Manajemen Risiko',
                $object,
                [$defaultMenimbang, $defaultMemutuskan]
            );
            $draft = [
                'perihal' => $auditPlan->title,
                'department_id' => $auditPlan->division_id,
                'ketua_tim_id' => $auditPlan->auditor_id,
                // Penanggungjawab & Penyelia SPT = yang ditetapkan pada Annual Audit (tidak diubah di SPT)
                'penanggungjawab_id' => $auditPlan->penanggungjawab_id,
                'penyelia_id' => $auditPlan->penyelia_id,
            ];
        }
        $draft += [
            'penanggungjawab_id' => null,
            'penyelia_id' => null,
            'anggota_ids' => [],
        ];

        return view('spt.create', compact(
            'users', 'departments', 'generatedNomor', 'sptType', 'typeLabel',
            'defaultMenimbang', 'defaultMengingat', 'defaultMemutuskan',
            'defaultStart', 'defaultEnd', 'calendarWarning', 'auditPlan', 'draft'
        ));
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        $riksus = Portal::isRiksus();
        // SPT baru wajib berasal dari Annual Audit ("Add Draft Annual Audit"); portal Audit Khusus: langsung
        if ($riksus) {
            $validated['audit_plan_id'] = null;
        } elseif (empty($validated['audit_plan_id'])) {
            throw ValidationException::withMessages(['audit_plan_id' => 'SPT harus dibuat dari Annual Audit lewat tombol "Add Draft Annual Audit".']);
        }

        $auditPlan = ! empty($validated['audit_plan_id']) ? AuditPlan::find($validated['audit_plan_id']) : null;
        abort_if($auditPlan && ! $auditPlan->canCreateSpt($request->user()), 403, 'Draft SPT dari Annual Audit ini hanya dapat dibuat oleh Penyelia yang ditetapkan pada Annual Audit.');
        if ($auditPlan && $auditPlan->spts()->exists()) {
            return redirect()->route('spt.index')->with('error', 'Annual Audit '.$auditPlan->nomor_pkpt.' sudah memiliki SPT, sehingga tidak dapat dibuatkan SPT kedua.');
        }

        $anggotaIds = $validated['anggota_ids'] ?? [];
        unset($validated['anggota_ids']);

        // Penanggungjawab & Penyelia mengikuti Annual Audit; Penyelia hanya memilih Ketua Tim & Anggota Tim
        $validated['penanggungjawab_id'] = $auditPlan->penanggungjawab_id ?? $validated['penanggungjawab_id'] ?? null;
        $validated['penyelia_id'] = $auditPlan ? $auditPlan->penyelia_id : ($validated['penyelia_id'] ?? null);
        if (! $validated['penanggungjawab_id']) {
            throw ValidationException::withMessages(['penanggungjawab_id' => 'Annual Audit ini belum memiliki Penanggungjawab. Minta Administrator menetapkannya lewat Edit Plan.']);
        }

        $sptData = $validated;
        $sptData['tipe_spt'] = $riksus ? 'DA-003SPT' : $request->input('tipe_spt', 'DA-001SPT');
        $sptData['status'] = 'REVIEW';
        $sptData['created_by'] = auth()->id();

        $spt = Spt::create($sptData);

        if (! empty($anggotaIds) && is_array($anggotaIds)) {
            $spt->anggotaTim()->sync($anggotaIds);
        } else {
            $spt->anggotaTim()->detach();
        }

        (new AuditActivity(
            'spt',
            'SPT menunggu persetujuan Anda',
            "SPT {$spt->nomor_surat} — {$spt->perihal} diajukan dan menunggu persetujuan Anda sebagai Penanggungjawab.",
            route('spt.show', $spt),
            important: true,
        ))->sendTo($spt->penanggungjawab);

        return redirect()->route('spt.index')->with('status', 'Surat Perintah Tugas (SPT) berhasil dibuat dan diajukan untuk REVIEW Penanggungjawab!');
    }

    public function show(Spt $spt)
    {
        $user = auth()->user();

        // Selama REVIEW hanya Penanggungjawab, Penyelia, dan pembuat SPT yang dapat membuka draft
        if (! $spt->canView($user)) {
            return redirect()->route('spt.index')->with('warning', 'Surat Perintah Tugas (SPT) ini masih dalam status REVIEW dan belum disetujui oleh Penanggungjawab.');
        }

        $spt->load(['department', 'penanggungjawab', 'penyelia', 'ketuaTim', 'anggotaTim']);

        $review = [
            'canComment' => $spt->canComment($user),
            'canEdit' => $spt->canEditDraft($user),
            'isApprover' => $spt->isApprover($user),
            'threads' => SptReviewController::threads($spt, $user),
            'urls' => [
                'index' => route('spt.comments.index', $spt),
                'store' => route('spt.comments.store', $spt),
                'section' => route('spt.section.update', $spt),
                'resolve' => route('spt.comments.resolve', [$spt, '__ID__']),
                'destroy' => route('spt.comments.destroy', [$spt, '__ID__']),
            ],
        ];

        return view('spt.show', compact('spt', 'review'));
    }

    public function exportPdf(Spt $spt)
    {
        $user = auth()->user();

        if ($spt->isReview() && ! $spt->isApprover($user)) {
            return redirect()->route('spt.index')->with('warning', 'Surat Perintah Tugas (SPT) ini masih dalam status REVIEW dan belum dapat dicetak.');
        }

        $spt->load(['department', 'penanggungjawab', 'penyelia', 'ketuaTim', 'anggotaTim']);

        return view('spt.pdf', compact('spt'));
    }

    public function approve(Spt $spt)
    {
        $user = auth()->user();

        if (! $spt->isApprover($user)) {
            return redirect()->back()->with('error', 'Anda tidak memiliki hak akses untuk menyetujui SPT ini.');
        }

        $spt->update(['status' => 'APPROVED', 'approved_by' => $user->id, 'approved_at' => now()]);

        // Engagement dibuat otomatis saat SPT disetujui (langsung tahap Audit Program; Annual Audit ikut In Progress)
        AuditEngagement::ensureForSpt($spt, $user);

        $spt->load(['creator', 'penyelia', 'ketuaTim', 'anggotaTim']);
        (new AuditActivity(
            'spt',
            'SPT disetujui — Anda ditugaskan',
            "SPT {$spt->nomor_surat} — {$spt->perihal} telah disetujui. Anda tercantum dalam SPT ini.",
            route('spt.show', $spt),
        ))->sendTo($spt->creator, $spt->penyelia, $spt->ketuaTim, $spt->anggotaTim);

        return redirect()->route('spt.index')->with('status', 'Surat Perintah Tugas ('.$spt->nomor_surat.') berhasil disetujui (APPROVED)!');
    }

    /** Ubah SPT (Administrator) memakai form yang sama dengan pembuatan SPT. */
    public function edit(Request $request, Spt $spt)
    {
        abort_unless($spt->canEdit($request->user()), 403, 'SPT hanya dapat diubah oleh Penyelia selama masih REVIEW, atau oleh Administrator.');
        $spt->load('anggotaTim');
        $sptType = in_array($spt->tipe_spt, ['DA-001SPT', 'DA-002SPT', 'DA-003SPT'], true) ? $spt->tipe_spt : 'DA-001SPT';

        return view('spt.create', [
            'spt' => $spt,
            'users' => self::teamCandidates()->get(),
            'departments' => Department::options([$spt->department_id, $spt->auditPlan?->division_id]),
            'generatedNomor' => $spt->nomor_surat,
            'sptType' => $sptType,
            'typeLabel' => self::typeLabel($sptType),
            'defaultMenimbang' => $spt->menimbang,
            'defaultMengingat' => $spt->mengingat,
            'defaultMemutuskan' => $spt->memutuskan,
            'defaultStart' => ($spt->tanggal_mulai ?? $spt->tanggal_surat ?? now())->toImmutable(),
            'defaultEnd' => $spt->tanggal_selesai?->toImmutable(),
            'calendarWarning' => null,
            'auditPlan' => null,
            'draft' => [
                'perihal' => $spt->perihal,
                'department_id' => $spt->department_id,
                'ketua_tim_id' => $spt->ketua_tim_id,
                'penanggungjawab_id' => $spt->penanggungjawab_id,
                'penyelia_id' => $spt->penyelia_id,
                'anggota_ids' => $spt->anggotaTim->pluck('id')->all(),
            ],
        ]);
    }

    public function update(Request $request, Spt $spt)
    {
        $user = $request->user();
        abort_unless($spt->canEdit($user), 403, 'SPT hanya dapat diubah oleh Penyelia selama masih REVIEW, atau oleh Administrator.');
        $validated = $this->validated($request, $spt);

        $anggotaIds = $validated['anggota_ids'] ?? [];
        unset($validated['anggota_ids'], $validated['audit_plan_id'], $validated['tipe_spt']);
        // SPT dari Annual Audit: Penanggungjawab & Penyelia tetap mengikuti SPT (ditetapkan dari Annual Audit)
        if ($spt->audit_plan_id) {
            unset($validated['penanggungjawab_id'], $validated['penyelia_id']);
        }

        // Baris baru disamakan agar posisi komentar review cocok dengan teks dokumen
        foreach (array_keys(Spt::EDITABLE_SECTIONS) as $section) {
            $validated[$section] = str_replace("\r\n", "\n", trim($validated[$section]));
        }

        $spt->fill($validated);
        $changed = array_keys(array_intersect_key(Spt::EDIT_LABELS, $spt->getDirty()));
        $spt->save();
        $team = $spt->anggotaTim()->sync($anggotaIds);

        // Selama review: perubahan dicatat pada panel review dan highlight komentar disesuaikan
        if ($spt->isReview()) {
            $labels = array_map(fn (string $field) => Spt::EDIT_LABELS[$field], $changed);
            if (array_filter($team)) {
                $labels[] = 'Anggota Tim';
            }
            $spt->logEdit($user, $labels);

            foreach (array_intersect($changed, array_keys(Spt::EDITABLE_SECTIONS)) as $section) {
                SptComment::where('spt_id', $spt->id)->where('section', $section)->whereNull('parent_id')
                    ->get()->each->reanchor($spt->{$section});
            }

            if ($labels) {
                $spt->loadMissing(['penanggungjawab', 'penyelia', 'creator']);
                (new AuditActivity(
                    'spt',
                    'Draft SPT diperbarui',
                    "{$user->name} mengubah ".implode(', ', $labels)." pada SPT {$spt->nomor_surat}.",
                    route('spt.show', $spt),
                ))->sendTo($spt->penanggungjawab, $spt->penyelia, $spt->creator);
            }
        }

        // Administrator kembali ke daftar; Penyelia kembali ke halaman review
        return redirect()->route($user->can('manage-data') ? 'spt.index' : 'spt.show', $user->can('manage-data') ? [] : $spt)
            ->with('status', "Surat Perintah Tugas {$spt->nomor_surat} berhasil diperbarui.");
    }

    /** Hapus SPT (Administrator). Ditolak bila sudah dipakai Audit Engagement, temuan, atau LHP. */
    /** Unggah / ganti SPT bertanda tangan basah: Penyelia SPT, setelah SPT disetujui → SPT Completed. */
    public function uploadSigned(Request $request, Spt $spt)
    {
        abort_unless($spt->canUploadSigned($request->user()), 403, 'SPT bertanda tangan diunggah oleh Penyelia SPT setelah SPT disetujui.');
        $types = strtoupper(implode(', ', Spt::SIGNED_TYPES));
        $validator = Validator::make($request->all(), [
            'signed_file' => ['required', 'file', 'max:10240', 'mimes:'.implode(',', Spt::SIGNED_TYPES)],
        ], [
            'signed_file.required' => 'Pilih file SPT yang sudah ditandatangani.',
            'signed_file.mimes' => "SPT bertanda tangan harus berformat {$types}.",
            'signed_file.max' => 'Ukuran file maksimal 10 MB.',
        ]);
        if ($validator->fails()) {
            return back()->with('error', $validator->errors()->first());
        }

        $file = $request->file('signed_file');
        $first = blank($spt->signed_file_path);
        $disk = Storage::disk(Spt::SIGNED_DISK);
        if (! $first) {
            $disk->delete($spt->signed_file_path);
        }
        $spt->update([
            'signed_file_path' => $file->storeAs('spt-signed', Str::random(32).'.'.strtolower($file->getClientOriginalExtension()), Spt::SIGNED_DISK),
            'signed_file_name' => $file->getClientOriginalName(),
            'signed_uploaded_by' => $request->user()->id,
            'signed_uploaded_at' => now(),
        ]);

        $spt->load(['penanggungjawab', 'ketuaTim', 'anggotaTim']);
        (new AuditActivity(
            'spt',
            $first ? 'SPT selesai (Completed)' : 'SPT bertanda tangan diganti',
            "{$spt->nomor_surat} — SPT bertanda tangan diunggah oleh {$request->user()->name}.",
            route('spt.show', $spt),
        ))->sendTo($spt->penanggungjawab, $spt->ketuaTim, $spt->anggotaTim);

        return back()->with('status', "SPT bertanda tangan {$spt->nomor_surat} berhasil diunggah. SPT berstatus Completed.");
    }

    /** Lihat SPT bertanda tangan (siapa pun yang boleh membuka SPT). */
    public function signed(Spt $spt)
    {
        $disk = Storage::disk(Spt::SIGNED_DISK);
        abort_unless($spt->signed_file_path && $disk->exists($spt->signed_file_path), 404);
        abort_unless($spt->canView(auth()->user()), 403);

        return response()->file($disk->path($spt->signed_file_path), [
            'Content-Disposition' => 'inline; filename="'.addslashes($spt->signed_file_name ?: 'spt-bertanda-tangan').'"',
        ]);
    }

    public function destroy(Spt $spt)
    {
        $used = array_filter([
            'Audit Engagement' => $spt->engagements()->count(),
            'Temuan' => $spt->findings()->count(),
            'LHP' => $spt->lhps()->count(),
        ]);
        if ($used) {
            $detail = collect($used)->map(fn ($count, $module) => "{$module} {$count}")->implode(', ');

            return redirect()->route('spt.index')
                ->with('error', "SPT {$spt->nomor_surat} masih dipakai ({$detail}) sehingga tidak dapat dihapus.");
        }

        $spt->delete();

        return redirect()->route('spt.index')->with('status', "Surat Perintah Tugas {$spt->nomor_surat} dihapus.");
    }

    /** Calon tim SPT: user non-admin; di portal Audit Khusus hanya akun ber-Akses Riksus. */
    public static function teamCandidates()
    {
        return User::assignable()->when(Portal::isRiksus(), fn ($query) => $query->where('riksus_access', true));
    }

    /** Validasi tambah & ubah SPT. */
    private function validated(Request $request, ?Spt $spt = null): array
    {
        // SPT dari Annual Audit: Penanggungjawab & Penyelia diambil dari Annual Audit, bukan dari isian form
        $fromAnnualAudit = $spt ? $spt->audit_plan_id !== null : $request->filled('audit_plan_id');
        // Portal Audit Khusus: seluruh tim SPT harus akun ber-Akses Riksus
        $member = Portal::isRiksus() ? Rule::exists('users', 'id')->where('riksus_access', true) : 'exists:users,id';

        $validated = $request->validate([
            'tipe_spt' => 'nullable|string|max:50',
            'nomor_surat' => ['required', 'string', Rule::unique('spts', 'nomor_surat')->ignore($spt?->id)],
            'perihal' => 'required|string|max:255',
            'tanggal_surat' => 'required|date',
            'tanggal_mulai' => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'lokasi' => 'required|string|max:255',
            'ditugaskan_oleh' => 'nullable|string|max:255',
            // Group Divisi aktif; yang sudah tersimpan / milik Annual Audit asalnya tetap sah walau nonaktif
            'department_id' => ['required', Department::selectableRule([
                $spt?->department_id,
                AuditPlan::whereKey($request->input('audit_plan_id') ?: $spt?->audit_plan_id)->value('division_id'),
            ])],
            'audit_plan_id' => 'nullable|exists:audit_plans,id',
            'penanggungjawab_id' => [$fromAnnualAudit ? 'nullable' : 'required', $member],
            'penyelia_id' => [$fromAnnualAudit ? 'nullable' : 'required', $member],
            'ketua_tim_id' => ['nullable', $member],
            'anggota_ids' => 'nullable|array',
            'anggota_ids.*' => [$member],
            'menimbang' => 'required|string',
            'mengingat' => 'required|string',
            'memutuskan' => 'required|string',
        ], [
            'department_id.required' => 'Group Divisi wajib dipilih.',
            'department_id.exists' => 'Group Divisi harus dipilih dari daftar Group Divisi aktif.',
            'nomor_surat.unique' => 'Nomor surat sudah dipakai SPT lain.',
        ] + array_fill_keys(
            ['penanggungjawab_id.exists', 'penyelia_id.exists', 'ketua_tim_id.exists', 'anggota_ids.*.exists'],
            'Pilihan tim tidak valid'.(Portal::isRiksus() ? ': hanya akun ber-Akses Audit Khusus.' : '.')
        ) + [
        ]);

        // Tanggal selesai: nilai yang diisi (boleh diubah di luar 90 hari kerja); bila kosong
        // dihitung otomatis 90 hari kerja sesuai Kalender Kerja
        if (! empty($validated['tanggal_mulai']) && empty($validated['tanggal_selesai'])) {
            try {
                $validated['tanggal_selesai'] = app(WorkDayCalculator::class)
                    ->endDate($validated['tanggal_mulai'], Spt::DURATION_WORK_DAYS)
                    ->toDateString();
            } catch (CalendarNotAvailableException $e) {
                throw ValidationException::withMessages(['tanggal_mulai' => $e->getMessage()]);
            }
        }

        return $validated;
    }

    private static function typeLabel(string $sptType): string
    {
        return match ($sptType) {
            'DA-002SPT' => 'Desk Audit',
            'DA-003SPT' => 'Spesial Audit',
            default => 'PKPT',
        };
    }
}
