<?php

namespace App\Support\Backend;

use App\Models\Department;
use App\Models\Directorate;
use App\Models\GroupDivisionChange;
use App\Models\RiskLevel;
use App\Models\User;
use App\Models\WorkCalendar;

/**
 * Data yang dapat diekspor dari Backend Panel (Super Admin): dataset => [label, ikon, pembuat data].
 * Pembuat data mengembalikan ['headings' => [...], 'rows' => [[...], ...]].
 */
class BackendExports
{
    public const DATASETS = [
        'users' => ['Manajemen User', 'fa-users-gear'],
        'departments' => ['Group Divisi', 'fa-building'],
        'directorates' => ['Direktorat', 'fa-sitemap'],
        'structure-changes' => ['Perubahan Struktur', 'fa-code-branch'],
        'roles' => ['Role & Hak Akses', 'fa-user-shield'],
        'calendar' => ['Kalender Kerja (Hari Libur)', 'fa-calendar-days'],
        'risk-levels' => ['Master Level Risiko', 'fa-sliders'],
    ];

    public static function exists(string $dataset): bool
    {
        return $dataset === 'all' || array_key_exists($dataset, self::DATASETS);
    }

    public static function label(string $dataset): string
    {
        return $dataset === 'all' ? 'Seluruh Data Backend' : self::DATASETS[$dataset][0];
    }

    /** @return array{headings: array<int, string>, rows: array<int, array<int, mixed>>} */
    public static function build(string $dataset): array
    {
        return match ($dataset) {
            'users' => self::users(),
            'departments' => self::departments(),
            'directorates' => self::directorates(),
            'structure-changes' => self::structureChanges(),
            'roles' => self::roles(),
            'calendar' => self::calendar(),
            'risk-levels' => self::riskLevels(),
        };
    }

    private static function date($value, string $format = 'd M Y'): string
    {
        return $value ? $value->copy()->timezone(Department::HISTORY_TIMEZONE)->locale('id')->translatedFormat($format) : '';
    }

    private static function users(): array
    {
        $users = User::withTrashed()->with(['roles', 'department'])->orderBy('first_name')->get();

        return [
            'headings' => ['No', 'Nama', 'Email', 'Email Microsoft', 'Kode Pegawai', 'Jabatan', 'Group Divisi', 'Telepon', 'Jenis Akun', 'Status', 'Login Terakhir', 'Dibuat'],
            'rows' => $users->values()->map(fn (User $u, int $i) => [
                $i + 1, $u->name, $u->email, $u->microsoft_email, $u->employee_code, $u->job_title, $u->department?->name, $u->phone,
                User::roleLabel($u->primary_role),
                $u->trashed() ? 'Dihapus' : ($u->isActive() ? 'Aktif' : 'Nonaktif'),
                self::date($u->last_login, 'd M Y H:i'), self::date($u->created_at, 'd M Y H:i'),
            ])->all(),
        ];
    }

    private static function departments(): array
    {
        $departments = Department::ordered()->with('directorate')->withCount(['auditPlans', 'spts', 'engagements', 'findings', 'users'])->get();
        $lineage = Department::lineageMap();
        $codeById = $departments->pluck('code', 'id')->all();
        $codes = fn (array $ids) => implode(', ', array_filter(array_map(fn ($id) => $codeById[$id] ?? null, $ids)));

        return [
            'headings' => ['No', 'Kode Direktorat', 'Direktorat', 'Kode Group Divisi', 'Group Divisi', 'Pejabat', 'Status', 'Aktif Sejak', 'Aktif Sampai',
                'Pendahulu', 'Penerus', 'Annual Audit', 'SPT', 'Engagement', 'Temuan', 'User', 'Keterangan'],
            'rows' => $departments->values()->map(fn (Department $d, int $i) => [
                $d->sort_order < 999 ? $d->sort_order : $i + 1, $d->directorate?->code, $d->directorate?->name, $d->code, $d->name, $d->position,
                Department::STATUSES[$d->status ?? 'ACTIVE'] ?? $d->status, self::date($d->active_from), self::date($d->active_until),
                $codes($lineage[$d->id]['predecessors'] ?? []), $codes($lineage[$d->id]['successors'] ?? []),
                $d->audit_plans_count, $d->spts_count, $d->engagements_count, $d->findings_count, $d->users_count, $d->description,
            ])->all(),
        ];
    }

    private static function directorates(): array
    {
        $directorates = Directorate::ordered()->with(['departments' => fn ($query) => $query->ordered()])->withCount('findings')->get();

        return [
            'headings' => ['No', 'Kode', 'Direktorat', 'Pejabat', 'Status', 'Group Divisi Aktif', 'Daftar Group Divisi', 'Temuan', 'Keterangan'],
            'rows' => $directorates->values()->map(fn (Directorate $d, int $i) => [
                $d->sort_order < 999 ? $d->sort_order : $i + 1, $d->code, $d->name, $d->position, Directorate::STATUSES[$d->status] ?? $d->status,
                $d->departments->filter->isActive()->count(),
                $d->departments->map(fn (Department $g) => $g->code.' — '.$g->name.($g->isActive() ? '' : ' (Nonaktif)'))->implode("\n"),
                $d->findings_count, $d->description,
            ])->all(),
        ];
    }

    private static function structureChanges(): array
    {
        $changes = GroupDivisionChange::with(['items.department', 'creator'])->orderByDesc('effective_date')->orderByDesc('id')->get();
        $side = fn (GroupDivisionChange $change, string $role) => $change->items->where('role', $role)
            ->map(fn ($item) => trim(($item->department?->code ?? '').' — '.($item->department?->name ?? ''), ' —'))->implode("\n");

        return [
            'headings' => ['Tanggal Efektif', 'Jenis Perubahan', 'No. SK', 'Dari', 'Menjadi', 'Catatan', 'Dicatat oleh', 'Dicatat pada (WIB)'],
            'rows' => $changes->map(fn (GroupDivisionChange $c) => [
                self::date($c->effective_date), $c->type_label, $c->decree_number, $side($c, 'from'), $side($c, 'to'), $c->note,
                $c->creator?->name ?? 'Sistem', self::date($c->created_at, 'd M Y H:i'),
            ])->all(),
        ];
    }

    private static function roles(): array
    {
        $users = User::with(['roles', 'department'])->orderBy('first_name')->get();

        return [
            'headings' => ['Jenis Akun', 'Nama', 'Email', 'Jabatan', 'Group Divisi', 'Status'],
            'rows' => $users->sortBy(fn (User $u) => [User::roleLabel($u->primary_role), $u->name])->values()->map(fn (User $u) => [
                User::roleLabel($u->primary_role), $u->name, $u->email, $u->job_title, $u->department?->name, $u->isActive() ? 'Aktif' : 'Nonaktif',
            ])->all(),
        ];
    }

    private static function calendar(): array
    {
        $days = WorkCalendar::whereIn('status', [WorkCalendar::HOLIDAY, WorkCalendar::COMPANY_HOLIDAY])->orderBy('date')->get();

        return [
            'headings' => ['Tanggal', 'Hari', 'Tahun', 'Jenis', 'Keterangan'],
            'rows' => $days->map(fn (WorkCalendar $d) => [
                $d->date->locale('id')->translatedFormat('d F Y'), $d->day_name, $d->year, WorkCalendar::STATUSES[$d->status]['label'] ?? $d->status, $d->description,
            ])->all(),
        ];
    }

    private static function riskLevels(): array
    {
        return [
            'headings' => ['Urutan', 'Risk Level', 'Skor Minimum', 'Skor Maksimum', 'Warna'],
            'rows' => RiskLevel::orderBy('sort_order')->get()->map(fn (RiskLevel $l) => [$l->sort_order, $l->name, $l->min_score, $l->max_score, $l->color])->all(),
        ];
    }
}
