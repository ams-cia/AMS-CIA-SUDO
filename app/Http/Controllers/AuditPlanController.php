<?php

namespace App\Http\Controllers;

use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\User;
use App\Notifications\AuditActivity;
use App\Support\AuditPlanTimeline;
use App\Support\AuditTrail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AuditPlanController extends Controller
{
    private const PER_PAGE = 10;

    /** Nilai parameter ?year= untuk menampilkan semua tahun. */
    public const ALL_YEARS = 'all';

    /**
     * Daftar Annual Audit: filter Tahun, tab status, pencarian, dan filter Group Divisi dijalankan di backend
     * terhadap seluruh data, lalu dipaginasi.
     */
    public function index(Request $request): View
    {
        $selectedStatus = in_array($request->query('status'), AuditPlan::STATUSES, true) ? $request->query('status') : 'All';
        $search = trim((string) $request->query('search'));
        $divisionId = ctype_digit((string) $request->query('division')) ? (int) $request->query('division') : null;
        $years = AuditPlan::query()->distinct()->orderByDesc('fiscal_year')->pluck('fiscal_year')->map(fn ($year) => (int) $year);
        $year = $this->selectedYear($request, $years);

        $auditPlans = AuditPlan::with(['division', 'auditor', 'engagements', ...array_map(fn ($relation) => "latestSpt.{$relation}", AuditPlan::TEAM_RELATIONS)])
            ->when($year, fn ($query) => $query->where('fiscal_year', $year))
            ->when($selectedStatus !== 'All', fn ($query) => $query->where('status', $selectedStatus))
            ->when($divisionId, fn ($query) => $query->where('division_id', $divisionId))
            ->search($search)
            // Tahun terbaru lebih dulu (berlaku saat Semua Tahun), lalu urut Audit ID
            ->orderByDesc('fiscal_year')
            ->orderBy('nomor_pkpt')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Kartu ringkasan mengikuti tahun yang dipilih
        $countByStatus = AuditPlan::query()->when($year, fn ($query) => $query->where('fiscal_year', $year))
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('audit-plan.index', [
            'auditPlans' => $auditPlans,
            'selectedStatus' => $selectedStatus,
            'search' => $search,
            'divisionId' => $divisionId,
            'years' => $years,
            'year' => $year,
            // Filter memuat seluruh Group Divisi (data lama bisa memakai kode nonaktif); form ubah hanya yang aktif
            'divisions' => Department::ordered()->get(['id', 'name', 'code', 'status']),
            'totalPlans' => (int) $countByStatus->sum(),
            'inProgressCount' => (int) ($countByStatus['In Progress'] ?? 0),
            'completedCount' => (int) ($countByStatus['Completed'] ?? 0),
            'plannedCount' => (int) ($countByStatus['Planned'] ?? 0),
            // Rata-rata progress (angka sama dengan kolom Progress) untuk tahun yang dipilih
            'avgProgress' => (int) round(AuditPlan::with('engagements')->when($year, fn ($query) => $query->where('fiscal_year', $year))
                ->get()->avg(fn (AuditPlan $plan) => $plan->display_progress) ?? 0),
            // Tautan langsung (?detail=ID) membuka side panel; &edit=1 langsung ke mode ubah
            'openDetailId' => ctype_digit((string) $request->query('detail')) ? (int) $request->query('detail') : null,
            'openInEditMode' => $request->boolean('edit')
                && ($plan = AuditPlan::find($request->query('detail'))) !== null
                && $request->user()->can('manage-annual-audit', $plan),
            // Pilihan Penyelia pada form ubah: user mana pun selain Super Admin & Administrator
            'penyeliaOptions' => User::assignable()
                ->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name', 'employee_code']),
            // Penanggungjawab hanya diganti Administrator, dari daftar Penanggungjawab
            'penanggungjawabOptions' => User::penanggungjawabAccounts()->get(['id', 'first_name', 'last_name', 'employee_code']),
        ]);
    }

    /**
     * Tahun daftar Annual Audit: ?year=all = semua tahun (null); ?year=YYYY bila ada datanya;
     * tanpa pilihan = tahun Annual Audit yang dibuka lewat ?detail=ID, selain itu Semua Tahun (urut tahun terbaru di atas).
     *
     * @param  Collection<int, int>  $years
     */
    private function selectedYear(Request $request, Collection $years): ?int
    {
        $requested = (string) $request->query('year');

        if ($requested === self::ALL_YEARS) {
            return null;
        }
        if (ctype_digit($requested) && $years->contains((int) $requested)) {
            return (int) $requested;
        }
        if (ctype_digit((string) $request->query('detail')) && ($detailYear = AuditPlan::whereKey($request->query('detail'))->value('fiscal_year'))) {
            return (int) $detailYear;
        }

        return null;
    }

    /**
     * Progress Audit: timeline Annual Audit per tahun (batang jadwal, terlambat, perkiraan; rincian SPT, Engagement, KKP, DTS,
     * dan Laporan Audit) beserta panel Tim & Group Divisi.
     * Tanpa pilihan tahun = tahun terbaru yang ada datanya; ?year=all = Semua Tahun.
     */
    public function charter(Request $request): View
    {
        $years = AuditPlan::query()->distinct()->orderByDesc('fiscal_year')->pluck('fiscal_year')->map(fn ($year) => (int) $year);
        $year = $this->selectedYear($request, $years);
        if ($year === null && (string) $request->query('year') !== self::ALL_YEARS) {
            $year = $years->first();
        }

        $plans = AuditPlan::with(AuditPlanTimeline::relations())
            ->when($year, fn ($query) => $query->where('fiscal_year', $year))
            ->orderByDesc('fiscal_year')->orderBy('nomor_pkpt')->get();

        return view('audit-plan.charter', ['years' => $years, 'year' => $year, 'timeline' => AuditPlanTimeline::build($plans, $request->user())]);
    }

    public function create(Request $request): View
    {
        return view('audit-plan.create', [
            'divisions' => Department::options(),
            'penanggungjawabOptions' => User::penanggungjawabAccounts()->get(),
            // Akun Penanggungjawab yang membuat Annual Audit otomatis terpilih sebagai Penanggungjawab-nya
            'defaultPenanggungjawabId' => $request->user()->isPenanggungjawab() ? $request->user()->id : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);

        // Annual Audit tidak memuat tanggal rencana; tahun program dipilih di form dan menentukan Audit ID
        $auditPlan = AuditPlan::create($validated + [
            'nomor_pkpt' => AuditPlan::nextCode((int) $validated['fiscal_year']),
            'overall_progress' => 0,
            'created_by' => $request->user()->id,
        ]);

        $this->notifyPenanggungjawab($auditPlan, $request->user());

        // Kembali ke daftar tahun Annual Audit yang baru dibuat agar langsung terlihat
        return redirect()->route('audit-plans.index', ['year' => $auditPlan->fiscal_year])
            ->with('status', "Annual Audit {$auditPlan->nomor_pkpt} berhasil dibuat.");
    }

    /**
     * Detail Annual Audit. Side panel mengambilnya sebagai JSON; bila dibuka sebagai halaman
     * (tautan lama, hasil pencarian), user diarahkan ke daftar dengan panel detail terbuka.
     */
    public function show(Request $request, AuditPlan $auditPlan): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['plan' => $auditPlan->detailPayload()]);
        }

        return redirect()->route('audit-plans.index', ['detail' => $auditPlan->id]);
    }

    /** Form ubah berada di side panel daftar Annual Audit. */
    public function edit(AuditPlan $auditPlan): RedirectResponse
    {
        return redirect()->route('audit-plans.index', ['detail' => $auditPlan->id, 'edit' => 1]);
    }

    public function update(Request $request, AuditPlan $auditPlan): JsonResponse|RedirectResponse
    {
        $validated = $this->validated($request, $auditPlan);
        $previousPenyelia = $auditPlan->penyelia_id;
        $previousPenanggungjawab = $auditPlan->penanggungjawab_id;

        // Audit ID mengikuti tahun: bila tahun diganti, rencana mendapat nomor urut baru pada tahun tersebut
        if (isset($validated['fiscal_year']) && (int) $validated['fiscal_year'] !== (int) $auditPlan->fiscal_year) {
            $validated['nomor_pkpt'] = AuditPlan::nextCode((int) $validated['fiscal_year']);
        }

        $auditPlan->update($validated);

        // Penanggungjawab diberi tahu bila baru ditetapkan, atau bila Penyelia dikosongkan (Belum ditetapkan) agar ia memilihnya
        $penyeliaCleared = $previousPenyelia && ! $auditPlan->penyelia_id;
        if ((int) $auditPlan->penanggungjawab_id !== (int) $previousPenanggungjawab || $penyeliaCleared) {
            $this->notifyPenanggungjawab($auditPlan, $request->user());
        }

        // Penyelia baru diberi tahu bahwa ia dapat membuat SPT dari Annual Audit ini
        if ($auditPlan->penyelia_id && (int) $auditPlan->penyelia_id !== (int) $previousPenyelia) {
            (new AuditActivity(
                'spt',
                'Anda ditetapkan sebagai Penyelia Annual Audit',
                "{$auditPlan->nomor_pkpt} — {$auditPlan->title}. Buat SPT lewat menu Surat Perintah Tugas → Add Draft Annual Audit.",
                route('spt.index'),
                important: true,
            ))->sendTo($auditPlan->penyelia);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Annual Audit {$auditPlan->nomor_pkpt} berhasil diperbarui.",
                'plan' => $auditPlan->fresh()->detailPayload(),
                'row' => view('audit-plan.partials.row', ['plan' => $auditPlan->fresh()->load(['division', 'auditor'])])->render(),
            ]);
        }

        return redirect()->route('audit-plans.index', ['detail' => $auditPlan->id])
            ->with('status', "Annual Audit {$auditPlan->nomor_pkpt} berhasil diperbarui.");
    }

    /** Hapus Annual Audit (Administrator). Ditolak bila sudah menjadi dasar SPT atau Audit Engagement. */
    public function destroy(AuditPlan $auditPlan): RedirectResponse
    {
        $used = array_filter([
            'SPT' => $auditPlan->spts()->count(),
            'Audit Engagement' => $auditPlan->engagements()->count(),
        ]);
        if ($used) {
            $detail = collect($used)->map(fn ($count, $module) => "{$module} {$count}")->implode(', ');

            return redirect()->route('audit-plans.index', ['year' => $auditPlan->fiscal_year])
                ->with('error', "Annual Audit {$auditPlan->nomor_pkpt} masih dipakai ({$detail}) sehingga tidak dapat dihapus.");
        }

        $auditPlan->delete();
        AuditTrail::record('audit_plan.deleted', $auditPlan, ['audit_id' => $auditPlan->nomor_pkpt, 'title' => $auditPlan->title]);

        // Tetap di tahun yang sama; bila tahun itu sudah kosong, daftar kembali ke Semua Tahun
        return redirect()->route('audit-plans.index', ['year' => $auditPlan->fiscal_year])->with('status', "Annual Audit {$auditPlan->nomor_pkpt} dihapus.");
    }

    /**
     * Penilaian tahapan audit (0–100 per tahap), hanya oleh Admin. Progress Keseluruhan dihitung
     * sistem dari bobot × penilaian; tidak ada angka progress yang diketik langsung.
     */
    public function updateAssessment(Request $request, AuditPlan $auditPlan): JsonResponse
    {
        abort_unless($request->user()->isAdministrator(), 403);

        $stages = AuditPlan::stages();

        $rules = ['scores' => ['required', 'array']];
        $messages = [];
        foreach ($stages as $key => $stage) {
            $rules["scores.{$key}"] = ['required', 'integer', 'between:0,100'];
            $messages["scores.{$key}.required"] = "Penilaian {$stage['label']} wajib diisi.";
            $messages["scores.{$key}.integer"] = "Penilaian {$stage['label']} harus berupa angka bulat.";
            $messages["scores.{$key}.between"] = "Penilaian {$stage['label']} harus antara 0–100.";
        }

        $scores = $request->validate($rules, $messages)['scores'];

        $before = ['scores' => array_column($auditPlan->assessment(), 'score', 'key'), 'overall_progress' => $auditPlan->overall_progress];

        $auditPlan->applyAssessment($scores);

        AuditTrail::record('audit_plan.assessment_updated', $auditPlan, [
            'audit_id' => $auditPlan->nomor_pkpt,
            'before' => $before,
            'after' => ['scores' => $auditPlan->stage_scores, 'overall_progress' => $auditPlan->overall_progress],
        ]);

        $fresh = $auditPlan->fresh();

        return response()->json([
            'message' => "Penilaian tahapan disimpan. Progress Keseluruhan: {$before['overall_progress']}% → {$fresh->overall_progress}%.",
            'plan' => $fresh->detailPayload(),
            'row' => view('audit-plan.partials.row', ['plan' => $fresh])->render(),
        ]);
    }

    /**
     * Buat draft SPT dari Annual Audit (form SPT sesuai tipe plan: PKPT / Desk Audit / Special Audit).
     */
    public function generateSpt($id): RedirectResponse
    {
        $auditPlan = AuditPlan::findOrFail($id);

        return redirect()->route('spt.create', ['audit_plan' => $auditPlan->id]);
    }

    /**
     * Validasi tambah & ubah. Group Divisi wajib berasal dari master Group Divisi (yang aktif).
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?AuditPlan $auditPlan = null): array
    {
        // Tipe lama (Financial, Operational, dst.) tetap sah untuk rencana yang sudah memakainya
        $types = array_keys(AuditPlan::TYPES);
        if ($auditPlan && ! in_array($auditPlan->type, $types, true)) {
            $types[] = $auditPlan->type;
        }

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            // Tahun program (tahun saja); wajib saat dibuat, saat diubah hanya bila dikirim
            'fiscal_year' => [$auditPlan ? 'sometimes' : 'bail', 'required', 'integer', Rule::in(AuditPlan::yearOptions())],
            'type' => ['required', Rule::in($types)],
            // Group Divisi aktif; Group Divisi lama (nonaktif) yang sudah tersimpan tetap sah
            'division_id' => ['required', 'integer', Department::selectableRule($auditPlan?->division_id)],
            'risk_level' => ['required', Rule::in(array_keys(AuditPlan::PRIORITIES))],
            // Tanggal rencana, Lead Auditor, Tujuan, dan Ruang Lingkup tidak diisi di Annual Audit:
            // jadwal & tim ditetapkan pada SPT, tujuan & ruang lingkup pada Audit Program
            'status' => ['required', Rule::in(AuditPlan::STATUSES)],
            'remarks' => ['nullable', 'string', 'max:5000'],
        ];

        // Penanggungjawab dipilih dari daftar Penanggungjawab saat Annual Audit dibuat;
        // setelahnya hanya Administrator yang dapat menggantinya
        $penanggungjawab = ['required', 'integer', Rule::in(User::penanggungjawabAccounts()->pluck('id')->all())];
        if (! $auditPlan) {
            $rules['penanggungjawab_id'] = $penanggungjawab;
        } elseif ($request->user()->isAdministrator() && $request->has('penanggungjawab_id')) {
            $rules['penanggungjawab_id'] = (int) $request->input('penanggungjawab_id') === (int) $auditPlan->penanggungjawab_id
                ? ['required', 'integer']
                : $penanggungjawab;
        }

        if ($auditPlan) {
            $rules += [
                // Penyelia ditetapkan saat Annual Audit diubah; hanya ia yang dapat membuat SPT-nya
                'penyelia_id' => ['nullable', 'integer', 'exists:users,id'],
                'actual_start_date' => ['nullable', 'date'],
                'actual_end_date' => ['nullable', 'date', 'after_or_equal:actual_start_date'],
            ];
        }

        $validated = $request->validate($rules, [
            'title.required' => 'Program Kerja Audit (Judul Audit) wajib diisi.',
            'fiscal_year.required' => 'Tahun wajib dipilih.',
            'fiscal_year.integer' => 'Tahun tidak valid.',
            'fiscal_year.in' => 'Tahun harus antara '.AuditPlan::FIRST_YEAR.'–'.max(AuditPlan::yearOptions()).'.',
            'type.required' => 'Tipe audit wajib dipilih.',
            'division_id.required' => 'Group Divisi wajib dipilih.',
            'division_id.exists' => 'Group Divisi harus dipilih dari daftar Group Divisi aktif.',
            'risk_level.required' => 'Prioritas wajib dipilih.',
            'actual_end_date.after_or_equal' => 'Actual End tidak boleh sebelum Actual Start.',
            'status.required' => 'Status wajib dipilih.',
            'penanggungjawab_id.required' => 'Penanggungjawab wajib dipilih.',
            'penanggungjawab_id.in' => 'Penanggungjawab harus dipilih dari daftar Penanggungjawab.',
        ]);

        // Overall Progress tidak termasuk di sini: dihitung sistem dari penilaian tahapan audit
        return $validated;
    }

    /** Penanggungjawab yang baru ditetapkan diberi tahu agar menetapkan Penyelia (kecuali ia sendiri yang menetapkan). */
    private function notifyPenanggungjawab(AuditPlan $auditPlan, User $actor): void
    {
        $auditPlan->load('penanggungjawab', 'penyelia');
        if (! $auditPlan->penanggungjawab || $auditPlan->penanggungjawab->is($actor)) {
            return;
        }

        // Penyelia Belum ditetapkan: Penanggungjawab diminta memilih Penyelia Annual Audit ini
        [$title, $message] = $auditPlan->penyelia_id
            ? ['Anda ditetapkan sebagai Penanggungjawab Annual Audit', "{$auditPlan->nomor_pkpt} — {$auditPlan->title}. Penyelia: {$auditPlan->penyelia?->name}."]
            : ['Pilih Penyelia Annual Audit', "{$auditPlan->nomor_pkpt} — {$auditPlan->title}: Penyelia belum ditetapkan. Anda Penanggungjawab-nya — pilih Penyelia lewat Edit Plan pada Annual Audit."];

        (new AuditActivity(
            'spt',
            $title,
            $message,
            route('audit-plans.index', ['detail' => $auditPlan->id, 'edit' => 1]),
            important: true,
        ))->sendTo($auditPlan->penanggungjawab);
    }
}
