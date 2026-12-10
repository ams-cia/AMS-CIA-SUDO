<?php

namespace App\Support;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Data halaman "Progress Audit" Annual Audit (timeline): satu baris per Annual Audit beserta tim dan Group Divisi-nya.
 * Hanya membaca data yang sudah ada; tidak ada angka contoh.
 *
 * - Jadwal : tanggal rencana Annual Audit; bila belum diisi, periode SPT terbarunya; bila tidak ada, "belum dijadwalkan".
 * - Terlambat : belum Completed dan tanggal selesai sudah lewat (dihitung sampai hari ini).
 * - Perkiraan terlambat : sedang berjalan, dan dengan laju progress saat ini selesainya melewati tanggal selesai.
 */
class AuditPlanTimeline
{
    /** Perkiraan baru dihitung setelah audit berjalan sekian hari (sebelumnya laju progress belum bermakna). */
    public const FORECAST_MIN_DAYS = 14;

    public const ROLES = ['penanggungjawab' => 'Penanggung Jawab', 'penyelia' => 'Penyelia', 'ketuaTim' => 'Ketua Tim', 'anggotaTim' => 'Anggota Tim'];

    /** Relasi yang perlu dimuat agar tidak ada query per baris. */
    public static function relations(): array
    {
        return ['division', 'auditor', 'penanggungjawab', 'penyelia', 'engagements', 'spts:id,audit_plan_id',
            ...array_map(fn (string $relation) => "latestSpt.{$relation}", AuditPlan::TEAM_RELATIONS)];
    }

    /**
     * @param  Collection<int, AuditPlan>  $plans
     * @return array{today: string, rows: array, team: array, areas: array}
     */
    public static function build(Collection $plans, ?User $user = null): array
    {
        $documents = new PlanDocumentProgress($plans, $user);
        $members = $plans->mapWithKeys(fn (AuditPlan $plan) => [$plan->id => self::members($plan)]);
        $rows = $plans->map(fn (AuditPlan $plan) => self::row($plan, $members[$plan->id], $documents))->values();
        $overdueIds = $rows->where('state', 'overdue')->pluck('id')->all();

        return [
            'today' => today()->toDateString(),
            'rows' => $rows->all(),
            'team' => self::team($members, $overdueIds),
            'areas' => $plans->filter(fn (AuditPlan $plan) => $plan->division !== null)->groupBy('division_id')
                ->map(fn (Collection $group) => [
                    'id' => $group->first()->division_id,
                    'name' => $group->first()->division->name,
                    'code' => $group->first()->division->code,
                    'count' => $group->count(),
                    'overdue' => $group->whereIn('id', $overdueIds)->count(),
                ])->sortBy('name')->values()->all(),
        ];
    }

    private static function row(AuditPlan $plan, array $members, PlanDocumentProgress $documents): array
    {
        $spt = $plan->latestSpt;
        [$start, $end, $source] = match (true) {
            $plan->start_date !== null && $plan->end_date !== null => [$plan->start_date, $plan->end_date, 'plan'],
            $spt?->tanggal_mulai !== null && $spt?->tanggal_selesai !== null => [$spt->tanggal_mulai, $spt->tanggal_selesai, 'spt'],
            default => [null, null, null],
        };
        if ($start && $end->lt($start)) {
            $end = $start;
        }
        $progress = $plan->display_progress;

        return [
            'id' => $plan->id,
            'code' => $plan->nomor_pkpt,
            'title' => $plan->title,
            'year' => (int) $plan->fiscal_year,
            'type' => $plan->typeLabel(),
            'status' => $plan->status,
            'priority' => $plan->priority_label,
            'progress' => $progress,
            'division_id' => $plan->division_id,
            'division' => $plan->division?->name,
            'division_code' => $plan->division?->code,
            'start' => $start?->toDateString(),
            'end' => $end?->toDateString(),
            'period' => self::period($start, $end),
            'source' => $source,
            'spt' => $spt?->nomor_surat,
            'members' => array_keys($members),
            'lead' => collect($members)->first(fn (array $member) => in_array('Ketua Tim', $member['roles'], true))['name'] ?? null,
            'children' => [...self::children($plan), ...$documents->rows($plan)],
            'url' => route('audit-plans.index', ['detail' => $plan->id]),
        ] + self::schedule($plan, $start, $end, $progress);
    }

    /** Keadaan jadwal: state, lama terlambat (hari), dan ujung batang merah / kuning. */
    private static function schedule(AuditPlan $plan, ?CarbonInterface $start, ?CarbonInterface $end, int $progress): array
    {
        $result = fn (string $state, int $late = 0, ?CarbonInterface $until = null) => ['state' => $state, 'late' => $late, 'late_until' => $until?->toDateString()];
        $today = today();

        if (! $start) {
            return $result('unscheduled');
        }
        if ($plan->status === 'Completed') {
            $finished = $plan->actual_end_date;

            return $finished && $finished->gt($end)
                ? $result('done_late', (int) $end->diffInDays($finished), $finished)
                : $result('done');
        }
        if ($plan->status === 'Cancelled') {
            return $result('cancelled');
        }
        if ($end->lt($today)) {
            return $result('overdue', (int) $end->diffInDays($today), $today);
        }

        $elapsed = $start->lte($today) ? (int) $start->diffInDays($today) : 0;
        if ($plan->status === 'In Progress' && $progress > 0 && $elapsed >= self::FORECAST_MIN_DAYS) {
            $forecast = $start->copy()->addDays((int) ceil($elapsed * 100 / $progress));
            if ($forecast->gt($end)) {
                return $result('trending', (int) $end->diffInDays($forecast), $forecast);
            }
        }

        return $result('on_track');
    }

    /** Rincian di bawah baris: SPT terbaru dan Audit Engagement (KKP, DTS, Laporan: PlanDocumentProgress). */
    private static function children(AuditPlan $plan): array
    {
        $spt = $plan->latestSpt;
        $children = [$spt
            ? self::child('SPT', 'spt', $spt->nomor_surat, $spt->tanggal_mulai, $spt->tanggal_selesai)
            : self::child('SPT', 'spt', null, null, null, 'Belum dibuat')];

        foreach ($plan->engagements->sortBy('id') as $engagement) {
            $children[] = self::child('Engagement', 'engagement', $engagement->engagement_code, $engagement->start_date, $engagement->end_date,
                'Tahap '.AuditEngagement::stageMeta($engagement->current_stage)['code'], $engagement->progress);
        }
        if ($plan->engagements->isEmpty()) {
            $children[] = self::child('Engagement', 'engagement', null, null, null, 'Belum dibuat');
        }

        return $children;
    }

    private static function child(string $kind, string $type, ?string $label, ?CarbonInterface $start, ?CarbonInterface $end, ?string $note = null, ?int $progress = null): array
    {
        return ['kind' => $kind, 'type' => $type, 'label' => $label, 'note' => $note, 'progress' => $progress, 'url' => null] + self::dates($start, $end);
    }

    /** @return array{start: ?string, end: ?string, period: ?string} */
    public static function dates(?CarbonInterface $start, ?CarbonInterface $end): array
    {
        if (! $start || ! $end) {
            return ['start' => null, 'end' => null, 'period' => null];
        }
        $end = $end->lt($start) ? $start : $end;

        return ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'period' => self::period($start, $end)];
    }

    private static function period(?CarbonInterface $start, ?CarbonInterface $end): ?string
    {
        $label = fn (CarbonInterface $date) => $date->copy()->locale('id')->translatedFormat('d M Y');

        return $start && $end ? $label($start).' – '.$label($end) : null;
    }

    /**
     * Tim audit per orang (aturan sama dengan AuditPlan::auditTeam()): SPT terbaru; sebelum ada SPT dari Annual Audit.
     *
     * @return array<int, array{user: User, name: string, roles: array<int, string>}>
     */
    private static function members(AuditPlan $plan): array
    {
        $spt = $plan->latestSpt;
        $holders = [
            'penanggungjawab' => [$spt?->penanggungjawab ?? $plan->penanggungjawab],
            'penyelia' => [$spt?->penyelia ?? $plan->penyelia],
            'ketuaTim' => [$spt?->ketuaTim ?? $plan->auditor],
            'anggotaTim' => $spt ? $spt->anggotaTim->all() : [],
        ];

        $members = [];
        foreach ($holders as $key => $users) {
            foreach (array_filter($users) as $user) {
                $members[$user->id] ??= ['user' => $user, 'name' => $user->name, 'roles' => []];
                $members[$user->id]['roles'][] = self::ROLES[$key];
            }
        }

        return $members;
    }

    /** Panel Tim: setiap orang beserta jumlah audit, perannya, dan audit yang terlambat. */
    private static function team(Collection $members, array $overdueIds): array
    {
        $team = [];
        foreach ($members as $planId => $people) {
            foreach ($people as $userId => $person) {
                $team[$userId] ??= [
                    'id' => $userId, 'name' => $person['name'], 'initials' => $person['user']->initials,
                    'photo' => $person['user']->profile_photo_url, 'count' => 0, 'overdue' => 0, 'roles' => [],
                ];
                $team[$userId]['count']++;
                $team[$userId]['overdue'] += in_array($planId, $overdueIds, true) ? 1 : 0;
                foreach ($person['roles'] as $role) {
                    $team[$userId]['roles'][$role] = ($team[$userId]['roles'][$role] ?? 0) + 1;
                }
            }
        }

        // Peran diurutkan dari Penanggung Jawab ke Anggota Tim, mis. "3 Penyelia · 1 Ketua Tim"
        return collect($team)->map(function (array $person) {
            $person['roles'] = collect(self::ROLES)->filter(fn (string $role) => isset($person['roles'][$role]))
                ->map(fn (string $role) => $person['roles'][$role].' '.$role)->values()->implode(' · ');

            return $person;
        })->sortBy('name')->values()->all();
    }
}
