<?php

namespace App\Support;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\User;
use App\Models\WorkingPaper;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Progress KKP, DTS, dan Laporan Audit setiap Annual Audit (halaman "Progress Audit"), dihitung dari approval yang sudah
 * tercatat. Nilai per dokumen (rata-rata bila lebih dari satu):
 * - KKP     : per Judul KKP  — diajukan 50%, disetujui Ketua Tim 100%.
 * - DTS     : per temuan     — disetujui / diteruskan Ketua Tim 50%, keputusan Penyelia (disetujui / ditolak) 100%.
 * - Laporan : diajukan 33%, disetujui Penanggungjawab 67%, Laporan bertanda tangan diunggah 100%.
 *
 * Batang: tanggal dokumen dibuat sampai selesai, atau sampai hari ini bila belum selesai.
 * Semua user melihat persentasenya; nomor, rincian, dan tautan dokumen hanya untuk nama di SPT-nya (AuditAccess).
 */
class PlanDocumentProgress
{
    public const KINDS = ['kkp' => 'KKP', 'dts' => 'DTS', 'lhp' => 'Laporan Audit'];

    /** @var Collection<int, Collection> dokumen per engagement / SPT */
    private Collection $papers;

    private Collection $findings;

    private Collection $looseFindings;

    private Collection $lhps;

    /** @var array<int, int> */
    private array $openEngagements = [];

    private array $openSpts = [];

    /** @param  Collection<int, AuditPlan>  $plans  dengan relasi engagements & spts */
    public function __construct(Collection $plans, ?User $user)
    {
        $engagementIds = $plans->flatMap(fn (AuditPlan $plan) => $plan->engagements->pluck('id'))->unique()->values()->all();
        $sptIds = $plans->flatMap(fn (AuditPlan $plan) => self::sptIds($plan))->unique()->values()->all();

        $this->papers = WorkingPaper::with('sections:id,working_paper_id,position,review_status')->whereIn('audit_engagement_id', $engagementIds)
            ->orderBy('id')->get(['id', 'audit_engagement_id', 'wp_code', 'status', 'created_at', 'reviewed_at'])->toBase()->groupBy('audit_engagement_id');
        $findings = Finding::query()->where(fn ($query) => $query->whereIn('audit_engagement_id', $engagementIds)
            ->orWhere(fn ($query) => $query->whereNull('audit_engagement_id')->whereIn('spt_id', $sptIds)))->orderBy('nomor_dts')
            ->get(['id', 'audit_engagement_id', 'spt_id', 'nomor_dts', 'dts_stage', 'created_at', 'updated_at', 'penyelia_approved_at', 'penyelia_rejected_at'])->toBase();
        $this->findings = $findings->whereNotNull('audit_engagement_id')->groupBy('audit_engagement_id');
        $this->looseFindings = $findings->whereNull('audit_engagement_id')->groupBy('spt_id'); // temuan lama tanpa engagement
        $this->lhps = Lhp::query()->whereIn('spt_id', $sptIds)->orderBy('id')
            ->get(['id', 'spt_id', 'nomor_lhp', 'status', 'signed_file_path', 'signed_uploaded_at', 'created_at'])->toBase()->groupBy('spt_id');

        if ($user) {
            $this->openEngagements = AuditEngagement::query()->openTo($user)->whereKey($engagementIds)->pluck('id')->all();
            $this->openSpts = AuditAccess::seesAll($user) ? $sptIds : AuditAccess::sptIds($user)->whereKey($sptIds)->pluck('id')->all();
        }
    }

    /** @return array<int, array> baris KKP, DTS, dan Laporan Audit sebuah Annual Audit */
    public function rows(AuditPlan $plan): array
    {
        $engagementIds = $plan->engagements->pluck('id')->all();
        $sptIds = self::sptIds($plan);
        $pick = fn (Collection $groups, array $ids) => $groups->only($ids)->flatten(1);

        return [
            $this->kkp($pick($this->papers, $engagementIds)),
            $this->dts($pick($this->findings, $engagementIds)->concat($pick($this->looseFindings, $sptIds))),
            $this->lhp($pick($this->lhps, $sptIds)),
        ];
    }

    private function kkp(Collection $papers): array
    {
        // KKP lama tanpa Judul KKP dinilai dari statusnya
        $scores = $papers->flatMap(fn (WorkingPaper $paper) => $paper->sections->isNotEmpty()
            ? $paper->sections->map(fn ($section) => ['submitted' => 50, 'approved' => 100][$section->review_status ?? ''] ?? 0)
            : [['In Review' => 50, 'Reviewed' => 100][$paper->status] ?? 0]);
        $done = $papers->isNotEmpty() && $papers->every(fn (WorkingPaper $paper) => $paper->status === 'Reviewed');

        return $this->row('kkp', $papers, $scores, $done, $papers->max('reviewed_at'),
            fn (WorkingPaper $paper) => in_array($paper->audit_engagement_id, $this->openEngagements),
            $papers->pluck('wp_code')->implode(', '),
            $scores->filter(fn (int $score) => $score === 100)->count().' dari '.$scores->count().' Judul KKP disetujui Ketua Tim',
            fn (WorkingPaper $paper) => route('working-papers.show', $paper));
    }

    private function dts(Collection $findings): array
    {
        $scores = $findings->map(fn (Finding $finding) => ['DTS' => 50, 'Persetujuan' => 100, 'Ditolak' => 100][$finding->dts_stage] ?? 0);
        $rejected = $findings->where('dts_stage', 'Ditolak')->count();
        $decided = $scores->filter(fn (int $score) => $score === 100)->count();

        return $this->row('dts', $findings, $scores, $findings->isNotEmpty() && $decided === $findings->count(),
            $findings->map(fn (Finding $finding) => $finding->penyelia_approved_at ?? $finding->penyelia_rejected_at ?? $finding->updated_at)->max(),
            fn (Finding $finding) => $finding->audit_engagement_id !== null
                ? in_array($finding->audit_engagement_id, $this->openEngagements) : in_array($finding->spt_id, $this->openSpts),
            // DTS-2026-001-01 → DTS-2026-001
            $findings->map(fn (Finding $finding) => preg_replace('/^(DTS-\d{4}-\d+)-\d+$/', '$1', (string) $finding->nomor_dts))->filter()->unique()->implode(', '),
            ($decided - $rejected).' dari '.$findings->count().' temuan disetujui Penyelia'.($rejected ? ", {$rejected} ditolak" : ''),
            fn (Finding $finding) => route('findings.show', $finding));
    }

    private function lhp(Collection $lhps): array
    {
        $scores = $lhps->map(fn (Lhp $lhp) => match (true) {
            $lhp->isCompleted() => 100,
            $lhp->isApproved() => 67,
            $lhp->status === 'PENDING_APPROVAL' => 33,
            default => 0,
        });

        return $this->row('lhp', $lhps, $scores, $lhps->isNotEmpty() && $lhps->every(fn (Lhp $lhp) => $lhp->isCompleted()), $lhps->max('signed_uploaded_at'),
            fn (Lhp $lhp) => in_array($lhp->spt_id, $this->openSpts),
            $lhps->pluck('nomor_lhp')->implode(', '),
            $lhps->map(fn (Lhp $lhp) => match (true) {
                $lhp->isCompleted() => 'Completed',
                $lhp->isApproved() => 'Disetujui, menunggu Laporan bertanda tangan',
                $lhp->status === 'PENDING_APPROVAL' => 'Menunggu persetujuan Penanggungjawab',
                default => 'Draft',
            })->unique()->implode(', '),
            fn (Lhp $lhp) => route('lhps.show', $lhp));
    }

    private function row(string $kind, Collection $documents, Collection $scores, bool $done, ?CarbonInterface $finished, callable $open, string $label, string $note, callable $url): array
    {
        $row = ['kind' => self::KINDS[$kind], 'type' => $kind, 'label' => null, 'note' => 'Belum dibuat', 'start' => null, 'end' => null, 'period' => null, 'progress' => null, 'url' => null];
        if ($documents->isEmpty()) {
            return $row;
        }

        // 100% hanya bila seluruh dokumennya memang selesai
        $progress = $done ? 100 : min(99, (int) round($scores->avg() ?? 0));
        $start = $documents->min('created_at') ?? now();
        $visible = $documents->every($open);

        return array_merge($row, AuditPlanTimeline::dates($start, $done ? ($finished ?? now()) : now()), [
            'progress' => $progress,
            'note' => $done ? 'Selesai' : 'Sedang berjalan',
        ], $visible ? ['label' => $label, 'note' => $note, 'url' => $url($documents->first())] : [])
            + ['ongoing' => ! $done];
    }

    /** SPT milik Annual Audit: langsung, atau melalui engagement-nya. */
    private static function sptIds(AuditPlan $plan): array
    {
        return $plan->spts->pluck('id')->concat($plan->engagements->pluck('spt_id'))->filter()->unique()->values()->all();
    }
}
