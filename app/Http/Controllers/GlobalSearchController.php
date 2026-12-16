<?php

namespace App\Http\Controllers;

use App\Models\AuditDocument;
use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\AuditProcedure;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Recommendation;
use App\Models\RiskAssessment;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Support\Portal;
use App\Support\Risk\RiskAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Pencarian cepat di search bar header (Ctrl + K).
 */
class GlobalSearchController extends Controller
{
    public const MIN_QUERY_LENGTH = 2;

    public const PER_GROUP = 5;

    /** Grup hasil pencarian yang tersedia di portal Audit Khusus (Riksus). */
    private const RIKSUS_GROUPS = ['spt', 'wp', 'lhp'];

    public function __invoke(Request $request): JsonResponse
    {
        $rawQuery = Str::limit(trim((string) $request->query('q', '')), 100, '');

        if (mb_strlen($rawQuery) < 1) {
            return response()->json(['query' => $rawQuery, 'groups' => []]);
        }

        $user = $request->user();

        $groups = array_values(array_filter([
            $this->menuGroup($user, $rawQuery),

            // 0. Risk Assessment Search (ID, risiko, proses, jenis, tingkat risiko, mitigasi) — sesuai hak akses & divisi user
            RiskAccess::can($user, 'view')
                ? $this->group('risk', 'Risk Assessment', 'fa-shield-halved',
                    $this->applySearch(
                        RiskAssessment::query()->with('department')->visibleTo($user),
                        ['risk_code', 'title', 'description', 'process', 'category', 'risk_level', 'control_description', 'mitigation', 'pic'],
                        [],
                        $rawQuery
                    )
                        ->orderBy('risk_code')
                        ->take(self::PER_GROUP)
                        ->get()
                        ->map(fn (RiskAssessment $risk) => [
                            'title' => $risk->title,
                            'subtitle' => $risk->risk_code.' • '.$risk->division_name.' • Skor '.$risk->risk_score,
                            'badge' => strtoupper($risk->risk_level),
                            'url' => route('risk-assessments.show', $risk),
                        ]))
                : null,

            // 0b. Audit Engagement Search (kode, judul, tahap, auditee, lead)
            $this->group('engagement', 'Audit Engagement', 'fa-handshake',
                $this->applySearch(
                    AuditEngagement::query()->with('department'),
                    ['engagement_code', 'title', 'current_stage', 'objective'],
                    [
                        'department' => ['name', 'code'],
                        'lead' => ['first_name', 'last_name'],
                        'auditPlan' => ['nomor_pkpt'],
                    ],
                    $rawQuery
                )
                    ->latest()
                    ->take(self::PER_GROUP)
                    ->get()
                    ->map(fn (AuditEngagement $engagement) => [
                        'title' => $engagement->title,
                        'subtitle' => $engagement->engagement_code.' • '.($engagement->department->name ?? '-').' • '.$engagement->current_stage,
                        'badge' => strtoupper($engagement->status),
                        'url' => route('audit-engagements.show', $engagement),
                    ])),

            // 1. SPT Search (Nomor Surat, Perihal, Tipe, Lokasi, Department Name, Auditor Names)
            $this->group('spt', 'Surat Perintah Tugas (SPT)', 'fa-file-signature',
                $this->applySearch(
                    Spt::query()->with('department'),
                    ['nomor_surat', 'perihal', 'tipe_spt', 'lokasi', 'status', 'menimbang', 'mengingat', 'memutuskan'],
                    [
                        'department' => ['name', 'code'],
                        'ketuaTim' => ['first_name', 'last_name', 'email'],
                        'anggotaTim' => ['first_name', 'last_name', 'email'],
                        'penanggungjawab' => ['first_name', 'last_name', 'email'],
                        'penyelia' => ['first_name', 'last_name', 'email'],
                    ],
                    $rawQuery
                )
                    ->latest()
                    ->take(self::PER_GROUP)
                    ->get()
                    ->map(fn (Spt $spt) => [
                        'title' => $spt->perihal ?: $spt->nomor_surat,
                        'subtitle' => $spt->nomor_surat.($spt->department ? ' • '.$spt->department->name : ''),
                        'badge' => $spt->status,
                        'url' => route('spt.show', $spt),
                    ])),

            // 2. Annual Audit (PKPT) Search
            $this->group('plan', 'Annual Audit (PKPT)', 'fa-calendar-check',
                $this->applySearch(
                    AuditPlan::query(),
                    ['nomor_pkpt', 'title', 'type', 'status', 'scope_description'],
                    [
                        'division' => ['name', 'code'],
                        'auditor' => ['first_name', 'last_name', 'email'],
                    ],
                    $rawQuery
                )
                    ->latest()
                    ->take(self::PER_GROUP)
                    ->get()
                    ->map(fn (AuditPlan $plan) => [
                        'title' => $plan->title,
                        'subtitle' => $plan->nomor_pkpt ?: 'Perencanaan Audit',
                        'badge' => $plan->status,
                        'url' => route('audit-plans.show', $plan),
                    ])),

            // 3. Audit Program (PKA) Search
            $this->group('pka', 'Audit Program', 'fa-list-check',
                $this->applySearch(
                    AuditProcedure::query()->visibleTo($user)->with('engagement'),
                    ['procedure_code', 'working_paper_code', 'area', 'objective', 'method', 'status'],
                    [
                        'engagement' => ['engagement_code', 'title'],
                        'auditor' => ['first_name', 'last_name', 'email'],
                    ],
                    $rawQuery
                )
                    ->latest()
                    ->take(self::PER_GROUP)
                    ->get()
                    ->map(fn (AuditProcedure $procedure) => [
                        'title' => $procedure->area,
                        'subtitle' => $procedure->procedure_code.' • '.$procedure->working_paper_code.' • '.($procedure->engagement->engagement_code ?? '-'),
                        'badge' => strtoupper($procedure->status),
                        'url' => route('audit-programs.show', $procedure),
                    ])),

            // 3b. Kertas Kerja Pemeriksaan (KKP) Search
            $this->group('wp', 'Kertas Kerja Pemeriksaan (KKP)', 'fa-folder-open',
                $this->applySearch(
                    WorkingPaper::query()->visibleTo($user)->with('engagement'),
                    ['wp_code', 'title', 'area', 'status'],
                    [
                        'engagement' => ['engagement_code', 'title'],
                        'preparer' => ['first_name', 'last_name'],
                    ],
                    $rawQuery
                )
                    ->latest()
                    ->take(self::PER_GROUP)
                    ->get()
                    ->map(fn (WorkingPaper $paper) => [
                        'title' => $paper->title,
                        'subtitle' => $paper->wp_code.' • '.$paper->area.' • '.($paper->engagement->engagement_code ?? '-'),
                        'badge' => strtoupper($paper->status),
                        'url' => route('working-papers.show', $paper),
                    ])),

            // 4. Finding (DTS) Search
            $this->group('finding', 'Daftar Temuan Sementara (DTS)', 'fa-magnifying-glass-chart',
                $this->applySearch(
                    Finding::query()->visibleTo($user)->with('engagement'),
                    ['nomor_dts', 'title', 'process', 'classification', 'audit_funding', 'additional_field', 'pic', 'kondisi', 'kriteria', 'sebab', 'akibat', 'rekomendasi', 'severity', 'status', 'dts_stage'],
                    ['engagement' => ['engagement_code', 'title'], 'department' => ['name']],
                    $rawQuery
                )
                    ->latest()
                    ->take(self::PER_GROUP)
                    ->get()
                    ->map(fn (Finding $finding) => [
                        'title' => $finding->title,
                        'subtitle' => ($finding->nomor_dts ?: 'Temuan audit').' • '.($finding->engagement->engagement_code ?? '-').' • '.$finding->dts_stage,
                        'badge' => $finding->severity,
                        'url' => route('findings.show', $finding),
                    ])),

            // 4b. Recommendations Search
            $this->group('recommendation', 'Recommendations', 'fa-lightbulb',
                $this->applySearch(
                    Recommendation::query()->with('finding'),
                    ['rec_code', 'recommendation', 'pic', 'priority', 'status'],
                    ['finding' => ['nomor_dts', 'title']],
                    $rawQuery
                )
                    ->latest()
                    ->take(self::PER_GROUP)
                    ->get()
                    ->map(fn (Recommendation $recommendation) => [
                        'title' => $recommendation->finding->title ?? $recommendation->rec_code,
                        'subtitle' => $recommendation->rec_code.' • PIC '.$recommendation->pic.' • target '.$recommendation->target_date->format('Y-m-d'),
                        'badge' => strtoupper($recommendation->display_status),
                        'url' => route('recommendations.show', $recommendation),
                    ])),

            // 4c. Audit Documents (unggahan) Search
            $this->group('document', 'Audit Documents', 'fa-file-lines',
                $this->applySearch(
                    AuditDocument::query()->visibleTo($user)->whereNull('superseded_at')->with('engagement'),
                    ['doc_code', 'title', 'category', 'description', 'file_name', 'status'],
                    ['engagement' => ['engagement_code', 'title']],
                    $rawQuery
                )
                    ->latest()
                    ->take(self::PER_GROUP)
                    ->get()
                    ->map(fn (AuditDocument $document) => [
                        'title' => $document->title,
                        'subtitle' => $document->doc_code.' • '.$document->category.' • '.$document->version,
                        'badge' => strtoupper($document->status),
                        'url' => route('documents.show', $document),
                    ])),

            // 5. LHP Search
            $this->group('lhp', 'Laporan Hasil Pemeriksaan (LHP)', 'fa-chart-pie',
                $this->applySearch(
                    Lhp::query()->visibleTo($user),
                    ['nomor_lhp', 'judul_lhp', 'ringkasan_eksekutif', 'kesimpulan', 'status'],
                    [],
                    $rawQuery
                )
                    ->latest()
                    ->take(self::PER_GROUP)
                    ->get()
                    ->map(fn (Lhp $lhp) => [
                        'title' => $lhp->judul_lhp,
                        'subtitle' => $lhp->nomor_lhp ?: 'Laporan Final Audit',
                        'badge' => $lhp->status,
                        'url' => route('lhps.show', $lhp),
                    ])),

            // 6. Department Search (Admin)
            $user->isAdministrator()
                ? $this->group('department', 'Group Divisi', 'fa-building',
                    $this->applySearch(
                        Department::query(),
                        ['name', 'code', 'description'],
                        [],
                        $rawQuery
                    )
                        ->latest()
                        ->take(self::PER_GROUP)
                        ->get()
                        ->map(fn (Department $department) => [
                            'title' => $department->name,
                            'subtitle' => 'Kode: '.$department->code,
                            'badge' => null,
                            // Ubah divisi di backend (Super Admin); Administrator membuka daftar divisi
                            'url' => $user->isSuperAdmin() ? route('backend.departments.edit', $department) : route('departments.index'),
                        ]))
                : null,
        ]));

        // Portal Audit Khusus (Riksus): hanya SPT, KKP, dan Laporan Audit (data sudah tersaring ke portal Riksus)
        if (Portal::isRiksus()) {
            $groups = array_values(array_filter($groups, fn (array $group) => in_array($group['key'], self::RIKSUS_GROUPS, true)));
        }

        return response()->json(['query' => $rawQuery, 'groups' => $groups]);
    }

    /**
     * General multi-word case-insensitive search helper for Eloquent queries.
     */
    private function applySearch(Builder $query, array $columns, array $relations, string $rawQuery): Builder
    {
        $terms = array_values(array_filter(explode(' ', Str::lower(trim($rawQuery)))));
        if (empty($terms)) {
            return $query;
        }

        return $query->where(function (Builder $outerQuery) use ($terms, $columns, $relations) {
            foreach ($terms as $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $outerQuery->where(function (Builder $termQuery) use ($like, $columns, $relations) {
                    foreach ($columns as $column) {
                        $termQuery->orWhereRaw("LOWER({$column}) LIKE ?", [$like]);
                    }
                    foreach ($relations as $relation => $relColumns) {
                        $termQuery->orWhereHas($relation, function (Builder $relQuery) use ($like, $relColumns) {
                            $relQuery->where(function (Builder $relSub) use ($like, $relColumns) {
                                foreach ($relColumns as $relCol) {
                                    $relSub->orWhereRaw("LOWER({$relCol}) LIKE ?", [$like]);
                                }
                            });
                        });
                    }
                });
            }
        });
    }

    /**
     * Menu aplikasi yang bisa dilompati dari search bar, sesuai role user.
     *
     * @return array<int, array<string, string>>
     */
    public static function menuItems(User $user): array
    {
        $items = [
            ['title' => 'Dashboard', 'subtitle' => 'Ringkasan audit & statistik', 'icon' => 'fa-house', 'url' => route('dashboard')],
            ...(RiskAccess::can($user, 'dashboard') ? [['title' => 'Dashboard Risk', 'subtitle' => 'Ringkasan risiko & ranking Group Divisi', 'icon' => 'fa-chart-column', 'url' => route('risk-assessments.dashboard')]] : []),
            ...(RiskAccess::can($user, 'view') ? [['title' => 'Risk Assessment', 'subtitle' => 'Daftar risiko per Group Divisi', 'icon' => 'fa-shield-halved', 'url' => route('risk-assessments.index')]] : []),
            ...(RiskAccess::can($user, 'import') ? [['title' => 'Import Risk Assessment', 'subtitle' => 'Unggah banyak risiko dari template Excel', 'icon' => 'fa-file-import', 'url' => route('risk-assessments.import.create')]] : []),
            ['title' => 'Audit Engagement', 'subtitle' => 'Lifecycle penugasan audit', 'icon' => 'fa-handshake', 'url' => route('audit-engagements.index')],
            ['title' => 'Surat Perintah Tugas (SPT)', 'subtitle' => 'Kelola surat penugasan audit', 'icon' => 'fa-file-signature', 'url' => route('spt.index')],
            ['title' => 'Annual Audit (PKPT)', 'subtitle' => 'Perencanaan audit tahunan', 'icon' => 'fa-calendar-check', 'url' => route('audit-plans.index')],
            ['title' => 'Kalender Kerja', 'subtitle' => 'Hari kerja, weekend & hari libur', 'icon' => 'fa-calendar-days', 'url' => route('calendar.index')],
            ['title' => 'Perhitungan Hari Kerja', 'subtitle' => 'Hitung tanggal selesai (mis. 90 hari kerja)', 'icon' => 'fa-calculator', 'url' => route('workdays.index')],
            ['title' => 'Audit Program', 'subtitle' => 'Prosedur audit, pengujian & kertas kerja (KKP)', 'icon' => 'fa-list-check', 'url' => route('audit-programs.index')],
            ['title' => 'Kertas Kerja Pemeriksaan', 'subtitle' => 'KKP format DA-005KKP', 'icon' => 'fa-folder-open', 'url' => route('working-papers.index')],
            ['title' => 'Daftar Temuan Sementara (DTS)', 'subtitle' => 'Temuan audit format DA-006DTS', 'icon' => 'fa-magnifying-glass-chart', 'url' => route('findings.index')],
            ['title' => 'Audit Documents', 'subtitle' => 'Repositori dokumen audit', 'icon' => 'fa-file-lines', 'url' => route('documents.index')],
            ['title' => 'Recommendations', 'subtitle' => 'Rekomendasi audit & implementation rate', 'icon' => 'fa-lightbulb', 'url' => route('recommendations.index')],
            ['title' => 'Follow Up / Tindak Lanjut', 'subtitle' => 'Monitoring tindak lanjut rekomendasi', 'icon' => 'fa-rotate-right', 'url' => route('tindak-lanjut.index')],
            ['title' => 'Audit Reports', 'subtitle' => 'Laporan audit — PDF & Excel', 'icon' => 'fa-file-export', 'url' => route('reports.index')],
            ['title' => 'Laporan Audit (LHP)', 'subtitle' => 'Laporan hasil pemeriksaan', 'icon' => 'fa-file-contract', 'url' => route('lhps.index')],
            ['title' => 'Notifikasi', 'subtitle' => 'Pusat notifikasi Anda', 'icon' => 'fa-bell', 'url' => route('notifications.index')],
            ['title' => 'Pengaturan Akun', 'subtitle' => 'Profil, foto & kata sandi', 'icon' => 'fa-user-gear', 'url' => route('profile.edit')],
        ];

        if ($user->isAdministrator()) {
            $items[] = ['title' => 'Group Divisi', 'subtitle' => 'Master data Group Divisi', 'icon' => 'fa-building', 'url' => route('departments.index')];
            $items[] = ['title' => 'Penanggungjawab', 'subtitle' => 'Daftar user yang boleh menjadi Penanggungjawab Annual Audit', 'icon' => 'fa-user-tie', 'url' => route('penanggungjawab.index')];
        }

        if ($user->isSuperAdmin()) {
            $items[] = ['title' => 'Backend Panel', 'subtitle' => 'Dashboard sistem Super Admin', 'icon' => 'fa-shield-halved', 'url' => route('backend.dashboard')];
            $items[] = ['title' => 'Manajemen User', 'subtitle' => 'Backend · akun, role, status user', 'icon' => 'fa-users-gear', 'url' => route('backend.users.index')];
            $items[] = ['title' => 'Manajemen Group Divisi', 'subtitle' => 'Backend · tambah, ubah, hapus Group Divisi', 'icon' => 'fa-building', 'url' => route('backend.departments.index')];
            $items[] = ['title' => 'Role & Hak Akses', 'subtitle' => 'Backend · daftar role & pemegangnya', 'icon' => 'fa-user-shield', 'url' => route('backend.roles.index')];
        }

        return $items;
    }

    private function menuGroup(User $user, string $query): ?array
    {
        $needle = Str::lower($query);

        $items = collect(static::menuItems($user))
            ->filter(fn (array $item) => Str::contains(Str::lower($item['title'].' '.$item['subtitle']), $needle))
            ->map(fn (array $item) => [...$item, 'badge' => null])
            ->take(self::PER_GROUP);

        return $this->group('menu', 'Menu', 'fa-compass', $items);
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function search(Builder $query, array $columns, string $like): Builder
    {
        return $query
            ->where(function (Builder $where) use ($columns, $like) {
                foreach ($columns as $column) {
                    // Tidak peka huruf besar/kecil di MySQL maupun PostgreSQL (ILIKE)
                    $where->orWhereLike($column, $like);
                }
            })
            ->latest()
            ->limit(self::PER_GROUP);
    }

    private function group(string $key, string $label, string $icon, $items): ?array
    {
        $items = collect($items)->values();

        return $items->isEmpty() ? null : [
            'key' => $key,
            'label' => $label,
            'icon' => $icon,
            'items' => $items->all(),
        ];
    }
}
